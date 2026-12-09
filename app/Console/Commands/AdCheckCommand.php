<?php

namespace App\Console\Commands;

use App\Models\AdGroupRole;
use App\Services\Auth\LdapRoleResolver;
use Database\Seeders\AdGroupRoleSeeder;
use Illuminate\Console\Command;
use LdapRecord\Container;
use LdapRecord\Models\ActiveDirectory\Entry;
use LdapRecord\Models\ActiveDirectory\Group;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;
use Throwable;

/**
 * Prove the Active Directory configuration of this installation (Lot 1).
 *
 * Checks, in order: the LDAP_* configuration is complete, the service account
 * binds, the base DN exists, every mapped group is reachable by DN or by CN,
 * and — with --user — an identity resolves to an application role. No password
 * bind is attempted for --user: group reading only.
 *
 * The service password is never printed; exception messages are redacted
 * before display and the command performs no network call while the
 * configuration is incomplete.
 */
class AdCheckCommand extends Command
{
    protected $signature = 'hse:ad-check
        {--user= : sAMAccountName to resolve}
        {--json : Machine-readable output}';

    protected $description = 'Verify the AD configuration, bind, base DN, group mappings and an optional identity';

    /** @var list<array{check: string, status: string, detail: string}> */
    private array $results = [];

    private string $password = '';

    public function handle(LdapRoleResolver $resolver): int
    {
        $configuration = config('ldap.connections.default');
        $configuration = is_array($configuration) ? $configuration : [];

        $this->password = (string) ($configuration['password'] ?? '');

        $missing = $this->checkConfiguration($configuration);

        if ($missing !== []) {
            $this->skipNetworkChecks('configuration missing');

            return $this->finish((bool) $this->option('json'));
        }

        if (! $this->checkBind()) {
            $this->skipNetworkChecks('bind failed');

            return $this->finish((bool) $this->option('json'));
        }

        $this->checkBaseDn((string) ($configuration['base_dn'] ?? ''));
        $this->checkGroups();

        $user = (string) $this->option('user');

        if ($user !== '') {
            $this->checkUser($user, $resolver);
        }

        return $this->finish((bool) $this->option('json'));
    }

    /**
     * @param  array<string, mixed>  $configuration
     * @return list<string> the missing environment key names
     */
    private function checkConfiguration(array $configuration): array
    {
        $hosts = array_values(array_filter(
            (array) ($configuration['hosts'] ?? []),
            static fn (mixed $host): bool => trim((string) $host) !== ''
        ));

        $missing = [];

        if ($hosts === []) {
            $missing[] = 'LDAP_HOST';
        }

        if (trim((string) ($configuration['base_dn'] ?? '')) === '') {
            $missing[] = 'LDAP_BASE_DN';
        }

        if (trim((string) ($configuration['username'] ?? '')) === '') {
            $missing[] = 'LDAP_USERNAME';
        }

        if ($this->password === '') {
            $missing[] = 'LDAP_PASSWORD';
        }

        if ($missing !== []) {
            $this->record('configuration', 'ko', 'missing '.implode(', ', $missing));

            return $missing;
        }

        $this->record('configuration', 'ok', sprintf(
            'host %s:%d, base DN %s, username %s, password set',
            $hosts[0],
            (int) ($configuration['port'] ?? 389),
            (string) $configuration['base_dn'],
            (string) $configuration['username'],
        ));

        return [];
    }

    private function checkBind(): bool
    {
        $name = config('ldap.default');

        try {
            Container::getConnection(is_string($name) ? $name : null)->connect();
        } catch (Throwable $exception) {
            $this->record('bind', 'ko', $this->safeMessage($exception->getMessage()));

            return false;
        }

        $this->record('bind', 'ok', 'service account authenticated');

        return true;
    }

    private function checkBaseDn(string $baseDn): void
    {
        try {
            $entry = Entry::find($baseDn);

            if ($entry === null) {
                $this->record('base DN', 'ko', $baseDn.' not found');

                return;
            }

            $this->record('base DN', 'ok', $baseDn.' exists');
        } catch (Throwable $exception) {
            $this->record('base DN', 'ko', $this->safeMessage($exception->getMessage()));
        }
    }

    private function checkGroups(): void
    {
        foreach ($this->mappings() as [$group, $role]) {
            try {
                if ($this->findGroup($group) === null) {
                    $this->record('group '.$group, 'ko', 'not found by DN or CN');

                    continue;
                }

                $this->record('group '.$group, 'ok', '-> '.$role);
            } catch (Throwable $exception) {
                $this->record('group '.$group, 'ko', $this->safeMessage($exception->getMessage()));
            }
        }
    }

    private function checkUser(string $username, LdapRoleResolver $resolver): void
    {
        try {
            $account = LdapUser::query()->where('samaccountname', '=', $username)->first();

            if ($account === null) {
                $this->record('user '.$username, 'ko', 'not found by sAMAccountName');

                return;
            }

            $groups = $account->groups()->recursive()->get()
                ->map(static fn ($group): array => array_values(array_filter([
                    $group->getDn(),
                    $group->getFirstAttribute('cn'),
                ])))
                ->flatten()
                ->filter(static fn (mixed $group): bool => is_string($group) && $group !== '')
                ->unique()
                ->values()
                ->all();

            $role = $resolver->resolve($groups);

            if ($role === null) {
                $this->record('user '.$username, 'ko', 'no mapped role among '.count($groups).' group(s)');

                return;
            }

            $this->record('user '.$username, 'ok', 'role '.$role->value.' among '.count($groups).' group(s)');
        } catch (Throwable $exception) {
            $this->record('user '.$username, 'ko', $this->safeMessage($exception->getMessage()));
        }
    }

    /**
     * @return list<array{0: string, 1: string}> group DN or name, role value
     */
    private function mappings(): array
    {
        $rows = AdGroupRole::query()->orderBy('priority')->get();

        if ($rows->isEmpty()) {
            return array_map(
                static fn (array $mapping): array => [$mapping['ad_group_dn_or_name'], $mapping['role']],
                AdGroupRoleSeeder::AD_GROUP_ROLES
            );
        }

        return $rows
            ->map(static fn (AdGroupRole $mapping): array => [$mapping->ad_group_dn_or_name, $mapping->role->value])
            ->all();
    }

    private function findGroup(string $group): ?Group
    {
        if (str_contains($group, '=')) {
            $found = Group::find($group);

            if ($found instanceof Group) {
                return $found;
            }
        }

        $firstRdn = explode(',', trim($group))[0];
        $position = strpos($firstRdn, '=');
        $cn = $position === false ? trim($firstRdn) : trim(substr($firstRdn, $position + 1));

        if ($cn === '') {
            return null;
        }

        return Group::query()->where('cn', '=', $cn)->first();
    }

    private function skipNetworkChecks(string $reason): void
    {
        foreach (['bind', 'base DN', 'group mappings'] as $check) {
            $this->record($check, 'skipped', 'not run ('.$reason.')');
        }

        $user = (string) $this->option('user');

        if ($user !== '') {
            $this->record('user '.$user, 'skipped', 'not run ('.$reason.')');
        }
    }

    private function record(string $check, string $status, string $detail): void
    {
        $this->results[] = ['check' => $check, 'status' => $status, 'detail' => $detail];
    }

    private function finish(bool $json): int
    {
        $total = count($this->results);
        $passed = count(array_filter($this->results, static fn (array $result): bool => $result['status'] === 'ok'));
        $ok = $total > 0 && $passed === $total;

        $summary = sprintf(
            '%d/%d check(s) passed. AD is %s.',
            $passed,
            $total,
            $ok ? 'ready' : 'NOT ready'
        );

        if ($json) {
            $this->line((string) json_encode([
                'ok' => $ok,
                'checks' => $this->results,
                'summary' => $summary,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($this->results as $result) {
                $this->line(sprintf(
                    '[%s] %s: %s',
                    $result['status'] === 'ok' ? 'OK' : 'KO',
                    $result['check'],
                    $result['detail']
                ));
            }

            $this->line('');
            $this->line('Summary: '.$summary);
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Exception messages never contain the password, but redact it anyway and
     * collapse whitespace so each check stays on one line.
     */
    private function safeMessage(string $message): string
    {
        if ($this->password !== '') {
            $message = str_replace($this->password, '[redacted]', $message);
        }

        $message = trim((string) preg_replace('/\s+/', ' ', $message));

        return mb_strlen($message) > 300 ? mb_substr($message, 0, 297).'...' : $message;
    }
}
