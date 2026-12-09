<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Exceptions\Auth\LoginDeniedException;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Authentication orchestration (architecture §8).
 *
 * Order: local administrator or local inspector, dev-only account (guarded), then AD.
 * A local administrator is never overwritten by directory synchronisation.
 *
 * `loginFromIdentity()` is the single synchronisation path applied once the
 * directory has proven the identity: it enforces the role, active-account and
 * collision rules.
 */
class LoginService
{
    public function __construct(
        private readonly DirectoryAuthenticator $directory,
        private readonly LdapRoleResolver $roleResolver,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws LoginDeniedException
     */
    public function attempt(string $username, string $password, ?Request $request = null): User
    {
        $username = self::normaliseUsername($username);

        $user = $this->attemptLocalAccount($username, $password)
            ?? $this->attemptDevAccount($username, $password)
            ?? $this->attemptDirectory($username, $password, $request);

        return $this->markLoggedIn($user);
    }

    /**
     * Apply the directory rules to an already-identified account.
     *
     * No credential is checked here: the caller has already proven the identity
     * through the directory password bind. Rules, in order:
     * a mapped AD group is required, the permanent local administrator is
     * never touched, a renamed account colliding with a username is refused,
     * a blocked account is refused, then display data is synchronised.
     *
     * @throws LoginDeniedException
     */
    public function loginFromIdentity(string $samAccountName, DirectoryIdentity $identity, ?Request $request = null): User
    {
        $username = self::normaliseUsername($samAccountName);

        if ($username === '') {
            $username = self::normaliseUsername($identity->username);
        }

        $role = $this->roleResolver->resolve($identity->groups);

        if ($role === null) {
            throw LoginDeniedException::noRole();
        }

        $user = User::query()->where('ad_guid', $identity->guid)->first();

        if ($user !== null && $user->is_local_admin) {
            throw LoginDeniedException::conflict();
        }

        if ($user === null) {
            $sameUsername = User::query()->where('username', $username)->first();

            if ($sameUsername !== null) {
                // Renamed AD account colliding with an existing local username:
                // refuse instead of overwriting (architecture §8.2 step 8).
                $this->audit->log(
                    'auth.account.conflict',
                    $sameUsername,
                    null,
                    ['username' => $sameUsername->username, 'ad_guid' => $sameUsername->ad_guid],
                    ['username' => $username, 'ad_guid' => $identity->guid],
                    $request,
                );

                throw LoginDeniedException::conflict();
            }

            $user = new User;
        }

        if ($user->exists && ! $user->is_active) {
            throw LoginDeniedException::inactive();
        }

        if ($user->exists && $user->username !== $username) {
            $taken = User::query()
                ->where('username', $username)
                ->whereKeyNot($user->getKey())
                ->exists();

            if ($taken) {
                throw LoginDeniedException::conflict();
            }
        }

        // Display data only: the role is resolved from AD groups above.
        $user->fill([
            'ad_guid' => $identity->guid,
            'username' => $username,
            'display_name' => $identity->displayName !== '' ? $identity->displayName : $username,
            'email' => $identity->email,
            'service' => $identity->service,
            'department_id' => $this->departmentId($identity->department) ?? $user->department_id,
            'role' => $role,
        ]);

        // A newly provisioned directory account is active; an existing blocked
        // account was refused above and is never re-enabled here.
        if (! $user->exists) {
            $user->is_active = true;
        }

        $user->save();

        return $user;
    }

    /**
     * Record a successful authentication. Shared by every entry point so the
     * last-login timestamp cannot diverge between the form and SSO.
     */
    public function markLoggedIn(User $user): User
    {
        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }

    public static function normaliseUsername(string $username): string
    {
        return mb_strtolower(trim($username));
    }

    /**
     * Local accounts: the permanent local administrator and local inspectors
     * (ad_guid empty, password set). Returns null to fall through to the dev
     * account and then AD when the row is a directory account, or when a
     * non-local-admin row has no password (dev-created rows, as before).
     *
     * @throws LoginDeniedException
     */
    private function attemptLocalAccount(string $username, string $password): ?User
    {
        $user = User::query()
            ->where('username', $username)
            ->first();

        if ($user === null) {
            return null;
        }

        if (! empty($user->ad_guid) && ! $user->is_local_admin) {
            return null;
        }

        if (! $user->is_local_admin && empty($user->password)) {
            return null;
        }

        if (! Hash::check($password, (string) $user->password)) {
            throw LoginDeniedException::invalidCredentials();
        }

        if (! $user->is_active) {
            throw LoginDeniedException::inactive();
        }

        return $user;
    }

    /**
     * Dev shortcut, inert unless APP_ENV=local AND HSE_DEV_LOGIN_ENABLED=true
     * (spec §4.4, architecture §8.4).
     *
     * @throws LoginDeniedException
     */
    private function attemptDevAccount(string $username, string $password): ?User
    {
        if (! $this->devLoginEnabled()) {
            return null;
        }

        $expectedUser = self::normaliseUsername((string) config('cod.dev_login.username'));
        $expectedPassword = (string) config('cod.dev_login.password');

        if ($expectedPassword === '' || $username !== $expectedUser || ! hash_equals($expectedPassword, $password)) {
            return null;
        }

        $user = User::query()->firstOrNew(['username' => $username]);

        if ($user->is_local_admin || ($user->exists && $user->ad_guid !== null)) {
            throw LoginDeniedException::conflict();
        }

        $role = UserRole::tryFrom((string) config('cod.dev_login.role')) ?? UserRole::HseInspector;

        $user->fill([
            'ad_guid' => null,
            'display_name' => 'Dev '.$role->value,
            'role' => $role,
            'is_local_admin' => false,
            'is_active' => true,
        ]);

        $user->save();

        return $user;
    }

    /**
     * @throws LoginDeniedException
     */
    private function attemptDirectory(string $username, string $password, ?Request $request): User
    {
        $identity = $this->directory->authenticate($username, $password);

        if ($identity === null) {
            throw LoginDeniedException::invalidCredentials();
        }

        return $this->loginFromIdentity($identity->username !== '' ? $identity->username : $username, $identity, $request);
    }

    private function departmentId(?string $departmentCode): ?int
    {
        if ($departmentCode === null || trim($departmentCode) === '') {
            return null;
        }

        return Department::query()
            ->where('code', mb_strtoupper(trim($departmentCode)))
            ->value('id');
    }

    private function devLoginEnabled(): bool
    {
        return app()->environment('local')
            && (bool) config('cod.dev_login.enabled')
            && filled(config('cod.dev_login.password'));
    }
}
