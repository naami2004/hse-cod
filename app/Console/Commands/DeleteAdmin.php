<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\LoginService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DeleteAdmin extends Command
{
    protected $signature = 'hse:delete-admin
        {username : Username of the admin account to delete}
        {--dry-run : Show what would be deleted, without writing anything}
        {--yes : Skip the confirmation prompt}
        {--force-local : Allow deleting the configured local administrator}';

    protected $description = 'Delete a local administrator account (blocked when history references it)';

    /**
     * @var array<string, string>
     */
    private const BLOCKING = [
        'cods (initiator)' => 'cods.initiator_id',
        'cods (closed by)' => 'cods.closed_by_user_id',
        'cod_comments' => 'cod_comments.user_id',
        'cod_status_history' => 'cod_status_history.actor_user_id',
        'cod_signatures' => 'cod_signatures.signed_by_user_id',
        'cod_department_links' => 'cod_department_links.created_by_user_id',
        'laureate_periods' => 'laureate_periods.created_by_user_id',
        'laureates (selected by)' => 'laureates.selected_by_user_id',
    ];

    /**
     * @var array<string, string>
     */
    private const INFORMATIONAL = [
        'app_settings (updated by)' => 'app_settings.updated_by_user_id',
        'cod_attachments (uploaded by)' => 'cod_attachments.uploaded_by_user_id',
        'cod_internal_attachments (uploaded by)' => 'cod_internal_attachments.uploaded_by_user_id',
        'audit_logs (actor)' => 'audit_logs.actor_user_id',
    ];

    public function handle(AuditLogger $audit): int
    {
        $username = LoginService::normaliseUsername((string) $this->argument('username'));

        $user = User::query()->where('username', $username)->first();

        if ($user === null) {
            $this->error("No user found with username '{$username}'.");

            return self::FAILURE;
        }

        if ($user->role !== UserRole::Admin) {
            $this->error("User '{$username}' is not an admin (role: {$user->role?->value}). This command only deletes admin accounts.");

            return self::FAILURE;
        }

        if (! $user->is_local_admin) {
            $this->error("User '{$username}' is an AD-managed administrator (is_local_admin = no), not a local administrator.");
            $this->line('This command only deletes local administrator accounts. Manage AD accounts in Active Directory instead.');

            return self::FAILURE;
        }

        $configuredLocalAdmin = LoginService::normaliseUsername((string) config('cod.local_admin.username', 'admin'));

        if ($username === $configuredLocalAdmin && ! $this->option('force-local')) {
            $this->error("User '{$username}' is the configured local administrator (offline emergency fallback).");
            $this->line('Deleting it removes local admin access if AD is unavailable. Reset it with `php artisan hse:create-local-admin` instead.');
            $this->line('If you really want to delete it, re-run with --force-local.');

            return self::FAILURE;
        }

        $otherAdmins = User::query()
            ->where('role', UserRole::Admin->value)
            ->whereKeyNot($user->getKey())
            ->count();

        if ($otherAdmins === 0) {
            $this->error('Refusing to delete this account because no other admin would remain.');

            return self::FAILURE;
        }

        $blocking = $this->counts(self::BLOCKING, (int) $user->getKey());
        $informational = $this->counts(self::INFORMATIONAL, (int) $user->getKey());

        $this->line('');
        $this->line("Account: {$user->username} (id {$user->getKey()}, role {$user->role->value}, local_admin ".($user->is_local_admin ? 'yes' : 'no').')');
        $this->line('');
        $this->info('Blocking references (restrictOnDelete):');
        $this->table(['Reference', 'Rows'], collect($blocking)->map(fn (int $count, string $label) => [$label, $count])->values()->all());
        $this->line('');
        $this->comment('Informational references (nullOnDelete / no FK, not blocking):');
        $this->table(['Reference', 'Rows'], collect($informational)->map(fn (int $count, string $label) => [$label, $count])->values()->all());

        $blockingTotal = array_sum($blocking);
        if ($blockingTotal > 0) {
            $this->line('');
            $this->error('This account cannot be deleted because history still references it.');
            $this->line('Deleting or reassigning those references would break the audit trail, so this command will not do it.');
            $this->line('Alternative: deactivate the account from Administration.');
            $this->line('If deactivation is blocked because this is the local admin, reset it with `php artisan hse:create-local-admin`.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->line('');
            $this->comment('Dry run: nothing was deleted.');

            return self::SUCCESS;
        }

        if (! $this->option('yes')) {
            $confirmed = $this->confirm(
                "Delete admin '{$user->username}' (id {$user->getKey()})? This cannot be undone.",
                false,
            );

            if (! $confirmed) {
                $this->line('Cancelled.');

                return self::SUCCESS;
            }
        }

        $payload = [
            'id' => $user->getKey(),
            'username' => $user->username,
            'display_name' => $user->display_name,
            'role' => $user->role->value,
            'is_local_admin' => (bool) $user->is_local_admin,
        ];

        DB::transaction(function () use ($audit, $user, $payload): void {
            $audit->log('admin.deleted', $user, null, null, $payload);

            if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->getKey())->delete();
            }

            $user->delete();
        });

        $this->removeEnvCredentials($payload['username']);

        $this->info("Admin '{$payload['username']}' (id {$payload['id']}) deleted.");

        return self::SUCCESS;
    }

    private function removeEnvCredentials(string $username): void
    {
        $suffix = $this->usernameSuffix($username);
        $keys = [
            "HSE_LOCAL_ADMIN_PASSWORD_HASH_{$suffix}",
            "HSE_LOCAL_ADMIN_USERNAME_{$suffix}",
            "HSE_LOCAL_ADMIN_DISPLAY_NAME_{$suffix}",
        ];

        $envPath = base_path('.env');
        if (! is_file($envPath) || ! is_readable($envPath) || ! is_writable($envPath)) {
            $this->warn("Account deleted, but .env credentials could not be cleaned (file not writable): {$envPath}");
            $this->line('Remove the HSE_LOCAL_ADMIN_*_'.$suffix.' entries from .env manually, otherwise the seeder may recreate this account.');

            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            $this->warn('Account deleted, but .env could not be read for credential cleanup.');

            return;
        }

        $kept = [];
        $removed = 0;
        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            $matches = false;
            foreach ($keys as $key) {
                if (str_starts_with($trimmed, $key.'=')) {
                    $matches = true;
                    $removed++;
                    break;
                }
            }
            if (! $matches) {
                $kept[] = $line;
            }
        }

        if ($removed === 0) {
            $this->line('No .env credential block found for this username (nothing to clean).');

            return;
        }

        $content = implode(PHP_EOL, $kept);
        if ($content !== '' && ! str_ends_with($content, PHP_EOL)) {
            $content .= PHP_EOL;
        }

        file_put_contents($envPath, $content, LOCK_EX);
        $this->info("Removed {$removed} .env credential line(s) for suffix {$suffix}.");
        $this->line('Run `php artisan config:clear` (and restart FPM if needed) so the seeder sees the change.');
    }

    private function usernameSuffix(string $username): string
    {
        $suffix = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $username) ?? $username);

        return trim($suffix, '_');
    }

    /**
     * @param  array<string, string>  $definitions
     * @return array<string, int>
     */
    private function counts(array $definitions, int $userId): array
    {
        $counts = [];

        foreach ($definitions as $label => $definition) {
            [$table, $column] = explode('.', $definition, 2);

            if (! Schema::hasTable($table)) {
                $counts[$label] = 0;

                continue;
            }

            $counts[$label] = (int) DB::table($table)->where($column, $userId)->count();
        }

        return $counts;
    }
}
