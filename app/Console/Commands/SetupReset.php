<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Re-open the first-run wizard: drop the completion flag and the stored
 * AD/SMTP settings (company/app names and branding are kept), and remove
 * network.json so the next container start falls back to plain HTTP.
 * Certificate material is left on disk.
 */
class SetupReset extends Command
{
    protected $signature = 'setup:reset {--force : Skip the confirmation prompt}';

    protected $description = 'Reset first-run setup (drops the completion flag and stored AD/SMTP settings)';

    /**
     * @var list<string>
     */
    private const KEYS = [
        'setup_completed',
        'ad_enabled',
        'ad_domain',
        'ad_netbios',
        'ad_dc_hosts',
        'ad_port',
        'ad_security_mode',
        'ad_base_dn',
        'ad_user_filter',
        'ad_bind_dn',
        'ad_bind_password_encrypted',
        'ad_group_users_dn',
        'ad_group_inspectors_dn',
        'ad_group_admins_dn',
        'smtp_host',
        'smtp_port',
        'smtp_username',
        'smtp_password_encrypted',
        'smtp_from_address',
        'smtp_from_name',
        'smtp_encryption',
    ];

    public function handle(AuditLogger $audit): int
    {
        if (! $this->option('force') && ! $this->confirm('Reset first-run setup? The wizard will be required again on next access.', false)) {
            $this->line('Cancelled.');

            return self::SUCCESS;
        }

        $deleted = 0;

        DB::transaction(function () use ($audit, &$deleted): void {
            $deleted = AppSetting::query()->whereIn('key', self::KEYS)->delete();

            $subject = User::query()
                ->where('role', UserRole::Admin->value)
                ->orderBy('id')
                ->first();

            $audit->log('setup.reset', $subject, $subject, null, [
                'deleted_settings' => $deleted,
            ]);
        });

        $networkPath = storage_path('app/setup/network.json');
        if (is_file($networkPath)) {
            unlink($networkPath);
            $this->line('Removed network state: '.str_replace(base_path(), '', $networkPath).' (HTTP default on next start).');
        }

        $this->info("Setup reset: {$deleted} setting row(s) deleted. Re-run the wizard (SETUP_TOKEN still applies), or set RESET_SETUP=true.");

        return self::SUCCESS;
    }
}
