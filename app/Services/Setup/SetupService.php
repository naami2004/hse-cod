<?php

namespace App\Services\Setup;

use App\Enums\UserRole;
use App\Models\AdGroupRole;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * First-run setup state (portable Docker image): completion flag, wizard
 * draft in the session, TLS material on disk and the runtime overrides
 * applied once setup is complete. Secrets are only ever stored encrypted
 * (AD/SMTP passwords) or hashed (the local administrator password).
 */
class SetupService
{
    /** @var list<string> */
    public const STEPS = ['admin', 'company', 'ad', 'network', 'smtp', 'summary'];

    public const SESSION_DRAFT = 'setup_wizard_draft';

    public const SESSION_VERIFIED = 'setup_verified';

    private const KEY_COMPLETED = 'setup_completed';

    /**
     * @return list<string>
     */
    public static function steps(): array
    {
        return self::STEPS;
    }

    public static function isValidStep(string $step): bool
    {
        return in_array($step, self::STEPS, true);
    }

    public static function nextStep(string $step): ?string
    {
        $index = array_search($step, self::STEPS, true);

        return $index === false ? null : (self::STEPS[$index + 1] ?? null);
    }

    public function isCompleted(): bool
    {
        try {
            $value = AppSetting::getValue(self::KEY_COMPLETED, '0');

            return $value === true || $value === 1 || (string) $value === '1';
        } catch (Throwable) {
            // Settings table absent (fresh install, pre-migration): the
            // wizard simply has not run yet.
            return false;
        }
    }

    public function allowReset(): bool
    {
        return (bool) config('cod.setup.allow_reset', false);
    }

    public function isBlocked(): bool
    {
        return $this->isCompleted() && ! $this->allowReset();
    }

    /**
     * The setup token: SETUP_TOKEN first, otherwise the file the Docker
     * entrypoint persists. Null when neither source provides one (the
     * wizard then fails closed).
     */
    public function resolveToken(): ?string
    {
        $token = config('cod.setup.token');
        if (is_string($token) && trim($token) !== '') {
            return trim($token);
        }

        $path = $this->tokenFilePath();
        if (is_file($path) && is_readable($path)) {
            $contents = trim((string) file_get_contents($path));

            return $contents !== '' ? $contents : null;
        }

        // Fallback: the unified first-run secrets file the entrypoint writes
        // (SETUP_TOKEN=<value> line next to APP_KEY=).
        $appKeyPath = storage_path('app/app_key.txt');
        if (is_file($appKeyPath) && is_readable($appKeyPath)) {
            foreach (file($appKeyPath, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (str_starts_with($line, 'SETUP_TOKEN=')) {
                    $contents = trim(substr($line, strlen('SETUP_TOKEN=')));

                    return $contents !== '' ? $contents : null;
                }
            }
        }

        return null;
    }

    public function tokenFilePath(): string
    {
        $configured = config('cod.setup.token_file');

        return is_string($configured) && $configured !== ''
            ? $configured
            : storage_path('app/setup_token.txt');
    }

    // --- Wizard draft (session) -------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function draft(): array
    {
        $draft = session(self::SESSION_DRAFT, []);

        return is_array($draft) ? $draft : [];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function putDraft(string $step, array $values): void
    {
        $draft = $this->draft();
        $draft[$step] = array_merge((array) ($draft[$step] ?? []), $values);
        $draft['current_step'] = self::nextStep($step) ?? $step;

        session([self::SESSION_DRAFT => $draft]);
    }

    public function currentStep(): string
    {
        $current = $this->draft()['current_step'] ?? null;

        return is_string($current) && self::isValidStep($current) ? $current : 'admin';
    }

    public function forgetDraft(): void
    {
        session()->forget([self::SESSION_DRAFT, self::SESSION_VERIFIED]);
    }

    // --- TLS / LDAP material on disk ---------------------------------------

    public function tlsDirectory(): string
    {
        return storage_path('app/setup/tls');
    }

    public function caCertPath(): string
    {
        return storage_path('app/ldap/ca.crt');
    }

    public function networkStatePath(): string
    {
        return storage_path('app/setup/network.json');
    }

    public function storeCaCert(UploadedFile $file): void
    {
        $directory = dirname($this->caCertPath());
        $this->ensureDirectory($directory);
        $file->move($directory, 'ca.crt');
        @chmod($this->caCertPath(), 0600);
    }

    public function storeTlsFiles(UploadedFile $certificate, UploadedFile $key): void
    {
        $this->ensureDirectory($this->tlsDirectory());
        $certificate->move($this->tlsDirectory(), 'cert.pem');
        $key->move($this->tlsDirectory(), 'key.pem');
        @chmod($this->tlsDirectory().'/cert.pem', 0600);
        @chmod($this->tlsDirectory().'/key.pem', 0600);
    }

    /**
     * Generate a self-signed pair with the openssl binary (array command:
     * no shell, so the FQDN cannot inject anything).
     */
    public function generateSelfSigned(string $fqdn): void
    {
        $this->ensureDirectory($this->tlsDirectory());

        $host = $this->sanitiseHostname($fqdn) ?: 'localhost';
        $cert = $this->tlsDirectory().'/cert.pem';
        $key = $this->tlsDirectory().'/key.pem';

        $process = proc_open([
            'openssl', 'req', '-x509', '-newkey', 'rsa:2048',
            '-keyout', $key, '-out', $cert, '-days', '3650', '-nodes',
            '-subj', '/CN='.$host,
            '-addext', 'subjectAltName=DNS:'.$host.',IP:127.0.0.1',
        ], [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        if (! is_resource($process)) {
            throw new \RuntimeException('openssl is not available.');
        }

        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        if ($exit !== 0 || ! is_file($cert) || ! is_file($key)) {
            throw new \RuntimeException('Self-signed certificate generation failed.'.($errors !== '' ? ' '.trim($errors) : ''));
        }

        @chmod($cert, 0600);
        @chmod($key, 0600);
    }

    public function sanitiseHostname(string $hostname): string
    {
        $hostname = preg_replace('/[^A-Za-z0-9.\-]/', '', trim($hostname)) ?? '';

        return trim($hostname, '.-');
    }

    /**
     * @param  array<string, mixed>  $network
     */
    public function writeNetworkState(array $network): void
    {
        $this->ensureDirectory(dirname($this->networkStatePath()));

        $payload = [
            'mode' => ($network['mode'] ?? 'http') === 'https' ? 'https' : 'http',
            'redirect_http' => (bool) ($network['redirect_http'] ?? false),
            'app_fqdn' => trim((string) ($network['app_fqdn'] ?? '')),
        ];

        file_put_contents(
            $this->networkStatePath(),
            json_encode($payload, JSON_PRETTY_PRINT)."\n",
            LOCK_EX,
        );
    }

    // --- Completion ---------------------------------------------------------

    /**
     * Commit the wizard draft: local administrator, settings, AD group
     * mappings and the audit row in one transaction, then the network
     * state file the Docker watcher applies.
     *
     * @param  array<string, mixed>  $draft
     *
     * @throws ValidationException when the administrator username collides
     *                             with an existing non-local account.
     */
    public function complete(array $draft, ?AuditLogger $audit = null): User
    {
        $audit ??= app(AuditLogger::class);

        $adminData = (array) ($draft['admin'] ?? []);
        $company = (array) ($draft['company'] ?? []);
        $ad = (array) ($draft['ad'] ?? []);
        $network = (array) ($draft['network'] ?? []);
        $smtp = (array) ($draft['smtp'] ?? []);

        $admin = DB::transaction(function () use ($adminData, $company, $ad, $network, $smtp, $audit): User {
            $username = (string) ($adminData['username'] ?? '');

            $existing = User::query()->where('username', $username)->first();
            if ($existing !== null && ! $existing->is_local_admin) {
                throw ValidationException::withMessages([
                    'username' => [__('validation.unique', ['attribute' => 'username'])],
                ]);
            }

            $admin = User::query()->updateOrCreate(
                ['username' => $username],
                [
                    'display_name' => trim((string) ($adminData['display_name'] ?? '')) ?: $username,
                    'role' => UserRole::Admin,
                    'is_local_admin' => true,
                    'is_active' => true,
                    'ad_guid' => null,
                    // Already a bcrypt hash; the hashed cast detects it.
                    'password' => (string) ($adminData['password_hash'] ?? ''),
                ],
            );

            $actorId = (int) $admin->getKey();
            $set = static fn (string $key, mixed $value) => AppSetting::setValue($key, $value, $actorId);

            $set(AppSetting::KEY_COMPANY_NAME, trim((string) ($company['company_name'] ?? '')));
            $set(AppSetting::KEY_APP_NAME, trim((string) ($company['app_name'] ?? '')));

            $adEnabled = (bool) ($ad['ad_enabled'] ?? false);
            $set('ad_enabled', $adEnabled ? '1' : '0');

            if ($adEnabled) {
                $baseDn = trim((string) ($ad['base_dn'] ?? ''));
                $dnFor = static fn (string $group): string => 'CN='.trim($group).','.$baseDn;

                $set('ad_domain', trim((string) ($ad['realm'] ?? '')));
                $set('ad_netbios', trim((string) ($ad['netbios'] ?? '')));
                $set('ad_dc_hosts', trim((string) ($ad['dc_hosts'] ?? '')));
                $set('ad_port', (int) ($ad['port'] ?? 389));
                $set('ad_security_mode', (string) ($ad['security_mode'] ?? 'none'));
                $set('ad_base_dn', $baseDn);
                $set('ad_user_filter', trim((string) ($ad['user_filter'] ?? '')));
                $set('ad_bind_dn', trim((string) ($ad['bind_dn'] ?? '')));
                $set('ad_bind_password_encrypted', (string) ($ad['ad_bind_password_encrypted'] ?? ''));
                $set('ad_group_users_dn', $dnFor((string) ($ad['group_users'] ?? 'HSE_App_Users')));
                $set('ad_group_inspectors_dn', $dnFor((string) ($ad['group_inspectors'] ?? 'HSE_App_Inspectors')));
                $set('ad_group_admins_dn', $dnFor((string) ($ad['group_admins'] ?? 'HSE_App_Admins')));

                $this->upsertGroupRole(UserRole::User, (string) AppSetting::getValue('ad_group_users_dn'), 1);
                $this->upsertGroupRole(UserRole::HseInspector, (string) AppSetting::getValue('ad_group_inspectors_dn'), 2);
                $this->upsertGroupRole(UserRole::Admin, (string) AppSetting::getValue('ad_group_admins_dn'), 3);
            } else {
                // No stale directory settings may survive a re-run.
                AppSetting::query()->whereIn('key', [
                    'ad_domain', 'ad_netbios', 'ad_dc_hosts', 'ad_port', 'ad_security_mode',
                    'ad_base_dn', 'ad_user_filter', 'ad_bind_dn', 'ad_bind_password_encrypted',
                    'ad_group_users_dn', 'ad_group_inspectors_dn', 'ad_group_admins_dn',
                ])->delete();
            }

            $effectiveFqdn = trim((string) (($network['app_fqdn'] ?? '') ?: ($ad['app_fqdn'] ?? '')));
            if ($effectiveFqdn !== '') {
                $set('app_fqdn', $effectiveFqdn);
            }

            $smtpEnabled = trim((string) ($smtp['host'] ?? '')) !== '';
            if ($smtpEnabled) {
                $set('smtp_host', trim((string) $smtp['host']));
                $set('smtp_port', (int) ($smtp['port'] ?? 25));
                $set('smtp_username', trim((string) ($smtp['username'] ?? '')));
                if (! empty($smtp['smtp_password_encrypted'])) {
                    $set('smtp_password_encrypted', (string) $smtp['smtp_password_encrypted']);
                }
                $set('smtp_from_address', trim((string) ($smtp['from_address'] ?? '')));
                $set('smtp_from_name', trim((string) ($smtp['from_name'] ?? '')));
                $set('smtp_encryption', trim((string) ($smtp['encryption'] ?? 'none')));
            }

            $audit->log('setup.completed', $admin, $admin, null, [
                'company_name' => trim((string) ($company['company_name'] ?? '')),
                'app_name' => trim((string) ($company['app_name'] ?? '')),
                'ad_enabled' => $adEnabled,
                'network_mode' => (string) ($network['mode'] ?? 'http'),
                'smtp_enabled' => $smtpEnabled,
            ]);

            // Marked last: any failure above leaves the wizard open.
            $set(self::KEY_COMPLETED, '1');

            return $admin;
        });

        $network['app_fqdn'] = trim((string) (($network['app_fqdn'] ?? '') ?: ($ad['app_fqdn'] ?? '')));
        $this->writeNetworkState($network);

        return $admin;
    }

    private function upsertGroupRole(UserRole $role, string $dn, int $priority): void
    {
        AdGroupRole::query()->updateOrCreate(
            ['role' => $role->value],
            ['ad_group_dn_or_name' => $dn, 'priority' => $priority],
        );
    }

    // --- Runtime overrides (called from AppServiceProvider::boot) -----------

    /**
     * When setup is complete, push the stored AD/SMTP settings into the
     * runtime configuration. Guarded throughout: no table, no completion
     * or an undecryptable secret simply leaves the environment config.
     */
    public function applyRuntimeOverrides(): void
    {
        try {
            $settings = AppSetting::query()->pluck('value', 'key')->all();
        } catch (Throwable) {
            return;
        }

        if (($settings[self::KEY_COMPLETED] ?? null) !== '1') {
            return;
        }

        if (($settings['ad_enabled'] ?? null) === '1') {
            $hosts = array_values(array_filter(array_map(
                'trim',
                explode(',', (string) ($settings['ad_dc_hosts'] ?? '')),
            )));
            $mode = (string) ($settings['ad_security_mode'] ?? 'none');

            if ($hosts !== []) {
                Config::set('ldap.connections.default.hosts', $hosts);
            }
            if (! empty($settings['ad_port'])) {
                Config::set('ldap.connections.default.port', (int) $settings['ad_port']);
            }
            if (! empty($settings['ad_base_dn'])) {
                Config::set('ldap.connections.default.base_dn', (string) $settings['ad_base_dn']);
            }
            if (! empty($settings['ad_bind_dn'])) {
                Config::set('ldap.connections.default.username', (string) $settings['ad_bind_dn']);
            }
            $bindPassword = $this->decryptOrNull((string) ($settings['ad_bind_password_encrypted'] ?? ''));
            if ($bindPassword !== null && $bindPassword !== '') {
                Config::set('ldap.connections.default.password', $bindPassword);
            }
            Config::set('ldap.connections.default.use_tls', $mode === 'ldaps');
            Config::set('ldap.connections.default.use_starttls', $mode === 'starttls');

            if (is_file($this->caCertPath())) {
                // The PHP ldap extension reads the CA bundle from this
                // environment variable; LdapRecord has no per-connection key.
                putenv('LDAPTLS_CACERT='.$this->caCertPath());
                $_ENV['LDAPTLS_CACERT'] = $this->caCertPath();
                $_SERVER['LDAPTLS_CACERT'] = $this->caCertPath();
            }
        }

        if (! empty($settings['smtp_host'])) {
            $encryption = (string) ($settings['smtp_encryption'] ?? 'none');

            Config::set('mail.mailers.smtp.host', (string) $settings['smtp_host']);
            Config::set('mail.mailers.smtp.port', (int) ($settings['smtp_port'] ?? 25));
            Config::set('mail.mailers.smtp.username', (string) ($settings['smtp_username'] ?? ''));
            $smtpPassword = $this->decryptOrNull((string) ($settings['smtp_password_encrypted'] ?? ''));
            if ($smtpPassword !== null) {
                Config::set('mail.mailers.smtp.password', $smtpPassword);
            }
            Config::set('mail.mailers.smtp.scheme', $encryption === 'ssl' ? 'smtps' : 'smtp');
            Config::set('mail.mailers.smtp.auto_tls', $encryption === 'tls');
            Config::set('mail.mailers.smtp.encryption', $encryption === 'none' ? null : $encryption);

            if (! empty($settings['smtp_from_address'])) {
                Config::set('mail.from.address', (string) $settings['smtp_from_address']);
            }
            if (! empty($settings['smtp_from_name'])) {
                Config::set('mail.from.name', (string) $settings['smtp_from_name']);
            }
        }
    }

    private function decryptOrNull(string $encrypted): ?string
    {
        if ($encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (Throwable) {
            return null;
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }
    }
}
