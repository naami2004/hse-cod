<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\LoginService;
use Illuminate\Console\Command;

/**
 * Create or reset the local permanent administrator (spec §4.4).
 * The password is always typed interactively and stored hashed only.
 */
class CreateLocalAdmin extends Command
{
    protected $signature = 'hse:create-local-admin
        {--username= : Username, defaults to config cod.local_admin.username}
        {--display-name= : Display name (defaults to config cod.local_admin.display_name)}
        {--password-hash= : Bcrypt/argon hash (non-interactive; NEVER pass a plain password as an argument)}';

    protected $description = 'Create or reset the local permanent administrator account';

    public function handle(AuditLogger $audit): int
    {
        $username = LoginService::normaliseUsername(
            (string) ($this->option('username') ?: config('cod.local_admin.username'))
        );

        if ($username === '') {
            $this->error('A username is required.');

            return self::FAILURE;
        }

        $displayName = trim((string) ($this->option('display-name') ?: config('cod.local_admin.display_name')));
        $passwordHash = (string) $this->option('password-hash');

        if ($passwordHash !== '') {
            $info = password_get_info($passwordHash);
            if (($info['algo'] ?? 0) === 0) {
                $this->error('The provided --password-hash is not a valid password hash.');

                return self::FAILURE;
            }

            $attributes = [
                'ad_guid' => null,
                'display_name' => $displayName,
                'role' => UserRole::Admin,
                'is_local_admin' => true,
                'is_active' => true,
                'password' => $passwordHash,
            ];
        } else {
            $password = (string) $this->secret('Password (at least 12 characters)');
            $confirmation = (string) $this->secret('Confirm password');

            if ($password === '' || $password !== $confirmation) {
                $this->error('Passwords are empty or do not match.');

                return self::FAILURE;
            }

            if (mb_strlen($password) < 12) {
                $this->error('The password must contain at least 12 characters.');

                return self::FAILURE;
            }

            $attributes = [
                'ad_guid' => null,
                'display_name' => $displayName,
                'role' => UserRole::Admin,
                'is_local_admin' => true,
                'is_active' => true,
                'password' => $password,
            ];
        }

        $user = User::updateOrCreate(
            ['username' => $username],
            $attributes
        );

        $audit->log('local_admin.upserted', $user, null, null, ['username' => $username]);

        $this->info("Local administrator '{$username}' created or reset.");

        return self::SUCCESS;
    }
}
