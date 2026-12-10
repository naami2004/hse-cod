<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Auth\LoginService;
use App\Services\Setup\AdConnectionTester;
use App\Services\Setup\SetupService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * First-run setup wizard (portable Docker image). The draft lives in the
 * session under `setup_wizard_draft`; passwords only ever enter it hashed
 * (local administrator) or encrypted (AD bind / SMTP). tokenView and the
 * wizard view are owned by the frontend layer.
 */
class SetupController extends Controller
{
    public function __construct(
        private readonly SetupService $setup,
        private readonly AdConnectionTester $adTester,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $this->guardNotCompleted();

        if (! $request->session()->get(SetupService::SESSION_VERIFIED)) {
            // Simplified first-run UX: the auto-generated/persisted setup
            // token (env, setup_token.txt, or app_key.txt) is verified
            // server-side — the user never has to type it. The token form
            // remains only as a fail-closed fallback when no token source
            // exists at all (non-Docker runs without SETUP_TOKEN).
            if ($this->setup->resolveToken() === null) {
                return view('setup.token', [
                    'tokenUnavailable' => true,
                ]);
            }

            $request->session()->regenerate();
            $request->session()->put(SetupService::SESSION_VERIFIED, true);
        }

        return redirect()->route('setup.step.show', ['step' => $this->setup->currentStep()]);
    }

    public function token(Request $request): RedirectResponse
    {
        $this->guardNotCompleted();

        $request->validate([
            'token' => ['required', 'string'],
        ]);

        $resolved = $this->setup->resolveToken();
        $submitted = trim((string) $request->input('token'));

        if ($resolved === null || $submitted === '' || ! hash_equals($resolved, $submitted)) {
            throw ValidationException::withMessages([
                'token' => [__('setup.token.invalid')],
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put(SetupService::SESSION_VERIFIED, true);

        return redirect()->route('setup.step.show', ['step' => 'admin']);
    }

    public function stepShow(Request $request, string $step): View|RedirectResponse
    {
        $this->guardNotCompleted();

        if (! SetupService::isValidStep($step)) {
            return redirect()->route('setup.step.show', ['step' => 'admin']);
        }

        if (! $request->session()->get(SetupService::SESSION_VERIFIED)) {
            return redirect()->route('setup.index');
        }

        return view('setup.wizard', [
            'step' => $step,
            'steps' => SetupService::STEPS,
            'draft' => $this->setup->draft(),
        ]);
    }

    public function stepStore(Request $request, string $step): RedirectResponse
    {
        $this->guardNotCompleted();

        if (! SetupService::isValidStep($step)) {
            return redirect()->route('setup.step.show', ['step' => 'admin']);
        }

        if (! $request->session()->get(SetupService::SESSION_VERIFIED)) {
            return redirect()->route('setup.index');
        }

        return match ($step) {
            'admin' => $this->storeAdmin($request),
            'company' => $this->storeCompany($request),
            'ad' => $this->storeAd($request),
            'network' => $this->storeNetwork($request),
            'smtp' => $this->storeSmtp($request),
            default => redirect()->route('setup.step.show', ['step' => 'summary']),
        };
    }

    public function complete(Request $request): RedirectResponse
    {
        $this->guardNotCompleted();

        if (! $request->session()->get(SetupService::SESSION_VERIFIED)) {
            return redirect()->route('setup.index');
        }

        $request->validate([
            'confirm' => ['required', 'accepted'],
        ]);

        try {
            $this->setup->complete($this->setup->draft());
        } catch (ValidationException $e) {
            return back()
                ->withErrors($e->errors())
                ->withInput($request->except(['password', 'password_confirmation', 'bind_password', 'ad_bind_password', 'smtp_password']));
        }

        $this->setup->forgetDraft();

        return redirect()->route('login')
            ->with('success', __('setup.completed_login'));
    }

    public function checklist(Request $request): Response|RedirectResponse
    {
        $allowed = $request->session()->get(SetupService::SESSION_VERIFIED)
            || $this->setup->isCompleted()
            || $this->setup->allowReset();

        if (! $allowed) {
            return redirect()->route('setup.index');
        }

        return response()
            ->view('setup.checklist-text', [
                'draft' => $this->setup->draft(),
                'appFqdn' => $this->setup->draft()['network']['app_fqdn']
                    ?? $this->setup->draft()['ad']['app_fqdn'] ?? '',
                'realm' => $this->setup->draft()['ad']['realm'] ?? '',
                'netbios' => $this->setup->draft()['ad']['netbios'] ?? '',
            ])
            ->header('Content-Disposition', 'attachment; filename="hse-cod-ad-checklist.txt"')
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    // --- Steps ---------------------------------------------------------------

    private function storeAdmin(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => [
                'required', 'string', 'min:3', 'max:100',
                'regex:/^[A-Za-z0-9._-]+$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $username = LoginService::normaliseUsername((string) $value);
                    $existing = User::query()->where('username', $username)->first();

                    // A re-run over an existing local administrator (reset
                    // path) overwrites it; any other account collides.
                    if ($existing !== null && ! $existing->is_local_admin) {
                        $fail(__('validation.unique', ['attribute' => $attribute]));
                    }
                },
            ],
            'password' => [
                'required', 'string', 'min:12', 'confirmed',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $password = (string) $value;
                    if (! preg_match('/[A-Za-z]/', $password) || ! preg_match('/[0-9]/', $password)) {
                        $fail(__('setup.admin.password_help'));
                    }
                },
            ],
            'password_confirmation' => ['required_with:password', 'string'],
            'display_name' => ['nullable', 'string', 'max:100'],
        ]);

        $username = LoginService::normaliseUsername($validated['username']);
        $displayName = trim((string) ($validated['display_name'] ?? ''));

        $this->setup->putDraft('admin', [
            'username' => $username,
            'display_name' => $displayName !== '' ? $displayName : $username,
            'password_hash' => Hash::make($validated['password']),
            // Placeholder only, so the summary can render its masked line.
            'password' => '********',
        ]);

        return redirect()->route('setup.step.show', ['step' => 'company']);
    }

    private function storeCompany(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:100'],
            'app_name' => ['required', 'string', 'max:100'],
        ]);

        $this->setup->putDraft('company', [
            'company_name' => trim($validated['company_name']),
            'app_name' => trim($validated['app_name']),
        ]);

        return redirect()->route('setup.step.show', ['step' => 'ad']);
    }

    private function storeAd(Request $request): RedirectResponse
    {
        $this->mergeAliases($request, [
            'ad_dc_hosts' => 'dc_hosts',
            'ad_port' => 'port',
            'ad_security_mode' => 'security_mode',
            'ad_base_dn' => 'base_dn',
            'ad_user_filter' => 'user_filter',
            'ad_bind_dn' => 'bind_dn',
            'ad_bind_password' => 'bind_password',
            'ad_realm' => 'realm',
            'ad_netbios' => 'netbios',
            'ad_app_fqdn' => 'app_fqdn',
            'ad_group_users' => 'group_users',
            'ad_group_inspectors' => 'group_inspectors',
            'ad_group_admins' => 'group_admins',
        ]);

        $enabled = $request->boolean('ad_enabled');
        $isTest = (string) $request->input('action') === 'test-ad';
        $existingEncrypted = $this->setup->draft()['ad']['ad_bind_password_encrypted'] ?? null;

        $rules = [
            'ad_enabled' => ['nullable', 'boolean'],
            'ca_cert' => ['nullable', 'file', 'max:64', $this->pemContentRule('BEGIN CERTIFICATE')],
        ];

        if ($enabled || $isTest) {
            $rules += [
                'dc_hosts' => ['required', 'string', 'max:500', $this->hostListRule()],
                'port' => ['required', 'integer', 'min:1', 'max:65535'],
                'security_mode' => ['required', 'string', 'in:none,starttls,ldaps'],
                'base_dn' => ['required', 'string', 'max:255', 'regex:/^[\w\s=.,\-]+$/'],
                'user_filter' => ['nullable', 'string', 'max:200'],
                'bind_dn' => ['required', 'string', 'max:500', 'regex:/^[\w\s=.,\-]+$/'],
                'bind_password' => [
                    filled($existingEncrypted) ? 'nullable' : 'required',
                    'string', 'max:1024',
                ],
                'realm' => ['nullable', 'string', 'max:255'],
                'netbios' => ['nullable', 'string', 'max:63', 'regex:/^[A-Za-z0-9\-]+$/'],
                'app_fqdn' => ['nullable', 'string', 'max:255', $this->hostnameRule()],
                'group_users' => ['nullable', 'string', 'max:100', 'regex:/^[^,=]+$/'],
                'group_inspectors' => ['nullable', 'string', 'max:100', 'regex:/^[^,=]+$/'],
                'group_admins' => ['nullable', 'string', 'max:100', 'regex:/^[^,=]+$/'],
            ];
        }

        // Accept ad_domain as an alias of realm (older forms).
        if (! $request->has('realm') && $request->has('ad_domain')) {
            $request->merge(['realm' => $request->input('ad_domain')]);
        }

        $validated = $request->validate($rules);

        // Store the CA bundle before any probe, so LDAPS verification uses it.
        if ($request->hasFile('ca_cert')) {
            $this->setup->storeCaCert($request->file('ca_cert'));
        }

        if ($isTest) {
            $plainPassword = (string) ($validated['bind_password'] ?? '');
            if ($plainPassword === '' && filled($existingEncrypted)) {
                try {
                    $plainPassword = Crypt::decryptString((string) $existingEncrypted);
                } catch (\Throwable) {
                    $plainPassword = '';
                }
            }

            $result = $this->adTester->test([
                'dc_hosts' => (string) ($validated['dc_hosts'] ?? ''),
                'port' => (int) ($validated['port'] ?? 389),
                'security_mode' => (string) ($validated['security_mode'] ?? 'none'),
                'base_dn' => (string) ($validated['base_dn'] ?? ''),
                'user_filter' => (string) ($validated['user_filter'] ?? ''),
                'bind_dn' => (string) ($validated['bind_dn'] ?? ''),
                'bind_password' => $plainPassword,
            ]);

            $back = back()->withInput($request->except(['bind_password', 'ad_bind_password']));

            return $result['ok']
                ? $back->with('success', __('setup.ad.test_ok').' '.$result['message'])
                : $back->with('warning', __('setup.ad.test_failed').' '.$result['message']);
        }

        $draft = ['ad_enabled' => $enabled];

        if ($enabled) {
            $encrypted = $existingEncrypted;
            if (! empty($validated['bind_password'])) {
                $encrypted = Crypt::encryptString((string) $validated['bind_password']);
            }

            $draft += [
                'dc_hosts' => trim((string) $validated['dc_hosts']),
                'port' => (int) $validated['port'],
                'security_mode' => (string) $validated['security_mode'],
                'base_dn' => trim((string) $validated['base_dn']),
                'user_filter' => trim((string) ($validated['user_filter'] ?? '')),
                'bind_dn' => trim((string) $validated['bind_dn']),
                'ad_bind_password_encrypted' => $encrypted,
                // Placeholder only, so the summary can render its masked line.
                'bind_password' => filled($encrypted) ? '********' : '',
                'realm' => trim((string) ($validated['realm'] ?? '')),
                'netbios' => trim((string) ($validated['netbios'] ?? '')),
                'app_fqdn' => trim((string) ($validated['app_fqdn'] ?? '')),
                'group_users' => trim((string) ($validated['group_users'] ?? '')) ?: 'HSE_App_Users',
                'group_inspectors' => trim((string) ($validated['group_inspectors'] ?? '')) ?: 'HSE_App_Inspectors',
                'group_admins' => trim((string) ($validated['group_admins'] ?? '')) ?: 'HSE_App_Admins',
            ];
        }

        $this->setup->putDraft('ad', $draft);

        return redirect()->route('setup.step.show', ['step' => 'network']);
    }

    private function storeNetwork(Request $request): RedirectResponse
    {
        $this->mergeAliases($request, ['network_mode' => 'mode']);

        $mode = (string) $request->input('mode', 'http');
        $isHttps = $mode === 'https';
        $certSource = (string) $request->input('cert_source', 'upload');

        $rules = [
            'mode' => ['required', 'string', 'in:http,https'],
            'app_fqdn' => ['nullable', 'string', 'max:255', $this->hostnameRule()],
            'redirect_http' => ['nullable', 'boolean'],
        ];

        if ($isHttps) {
            $rules['cert_source'] = ['required', 'string', 'in:upload,selfsigned'];

            if ($certSource === 'upload') {
                $rules['cert_file'] = ['required', 'file', 'max:64', $this->pemContentRule('BEGIN CERTIFICATE')];
                $rules['key_file'] = ['required', 'file', 'max:64', $this->pemContentRule('PRIVATE KEY')];
            }
        }

        $validated = $request->validate($rules);

        $draftFqdn = (string) ($this->setup->draft()['ad']['app_fqdn'] ?? '');
        $fqdn = trim((string) ($validated['app_fqdn'] ?? '')) ?: $draftFqdn;

        if ($isHttps && $certSource === 'upload') {
            $this->setup->storeTlsFiles($request->file('cert_file'), $request->file('key_file'));
        } elseif ($isHttps) {
            $this->setup->generateSelfSigned($fqdn !== '' ? $fqdn : 'localhost');
        }

        $this->setup->putDraft('network', [
            'mode' => $mode,
            'redirect_http' => $request->boolean('redirect_http'),
            'app_fqdn' => $fqdn,
            'cert_source' => $isHttps ? $certSource : null,
        ]);

        return redirect()->route('setup.step.show', ['step' => 'smtp']);
    }

    private function storeSmtp(Request $request): RedirectResponse
    {
        $this->mergeAliases($request, [
            'smtp_host' => 'host',
            'smtp_port' => 'port',
            'smtp_encryption' => 'encryption',
            'smtp_username' => 'username',
            'smtp_password' => 'password',
            'smtp_from_address' => 'from_address',
            'smtp_from_name' => 'from_name',
        ]);

        $isTest = (string) $request->input('action') === 'test-mail';
        $existingEncrypted = $this->setup->draft()['smtp']['smtp_password_encrypted'] ?? null;

        $rules = [
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:1024'],
            'from_address' => ['nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'encryption' => ['nullable', 'string', 'in:ssl,tls,none'],
            'test_recipient' => ['nullable', 'email', 'max:255'],
        ];

        $plainForTest = '';
        if ($isTest) {
            $rules['test_recipient'] = ['required', 'email', 'max:255'];
            $rules['host'] = ['required', 'string', 'max:255'];
            $plainForTest = (string) $request->input('password');
            if ($plainForTest === '' && filled($existingEncrypted)) {
                try {
                    $plainForTest = Crypt::decryptString((string) $existingEncrypted);
                } catch (\Throwable) {
                    $plainForTest = '';
                }
            }
        }

        $validated = $request->validate($rules);

        if ($isTest) {
            return $this->testMail($request, $validated, $plainForTest !== '' ? $plainForTest : (string) ($validated['password'] ?? ''));
        }

        $encrypted = $existingEncrypted;
        if (! empty($validated['password'])) {
            $encrypted = Crypt::encryptString((string) $validated['password']);
        }

        $this->setup->putDraft('smtp', [
            'host' => trim((string) ($validated['host'] ?? '')),
            'port' => isset($validated['port']) ? (int) $validated['port'] : null,
            'username' => trim((string) ($validated['username'] ?? '')),
            'smtp_password_encrypted' => $encrypted,
            // Placeholder only, so the summary can render its masked line.
            'password' => filled($encrypted) ? '********' : '',
            'from_address' => trim((string) ($validated['from_address'] ?? '')),
            'from_name' => trim((string) ($validated['from_name'] ?? '')),
            'encryption' => trim((string) ($validated['encryption'] ?? '')),
        ]);

        return redirect()->route('setup.step.show', ['step' => 'summary']);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function testMail(Request $request, array $validated, string $plainPassword): RedirectResponse
    {
        $encryption = trim((string) ($validated['encryption'] ?? 'none')) ?: 'none';

        Config::set('mail.mailers.setuptest', [
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => (string) $validated['host'],
            'port' => (int) ($validated['port'] ?? 25),
            'username' => (string) ($validated['username'] ?? ''),
            'password' => $plainPassword,
            'auto_tls' => $encryption === 'tls',
            'verify_peer' => true,
            'timeout' => 10,
            'local_domain' => parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST) ?: 'localhost',
        ]);

        $fromAddress = trim((string) ($validated['from_address'] ?? '')) ?: 'setup@localhost';
        Config::set('mail.from', [
            'address' => $fromAddress,
            'name' => trim((string) ($validated['from_name'] ?? '')) ?: 'HSE-COD',
        ]);

        $back = back()->withInput($request->except(['password', 'smtp_password']));

        try {
            Mail::mailer('setuptest')->raw(
                'HSE-COD setup test — OK',
                fn ($message) => $message
                    ->to((string) $validated['test_recipient'])
                    ->subject('HSE-COD setup test'),
            );
        } catch (\Throwable $e) {
            $message = $plainPassword !== '' ? str_replace($plainPassword, '***', $e->getMessage()) : $e->getMessage();

            return $back->with('warning', __('setup.smtp.test_failed').' '.mb_substr(trim((string) preg_replace('/\s+/', ' ', $message)), 0, 300));
        }

        return $back->with('success', __('setup.smtp.test_ok'));
    }

    // --- Validation helpers ---------------------------------------------------

    /**
     * The wizard blades prefix some field names (ad_*, smtp_*, network_mode);
     * canonical names are the contract, so aliases are folded into them.
     *
     * @param  array<string, string>  $aliases  submitted name => canonical name
     */
    private function mergeAliases(Request $request, array $aliases): void
    {
        $merged = [];
        foreach ($aliases as $alias => $canonical) {
            if ($request->has($alias) && ! $request->has($canonical)) {
                $merged[$canonical] = $request->input($alias);
            }
        }

        if ($merged !== []) {
            $request->merge($merged);
        }
    }

    private function guardNotCompleted(): void
    {
        if ($this->setup->isBlocked()) {
            abort(404);
        }
    }

    private function hostListRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            foreach (explode(',', (string) $value) as $host) {
                $host = trim($host);
                if ($host === '') {
                    $fail(__('validation.regex', ['attribute' => $attribute]));

                    return;
                }
                if (filter_var($host, FILTER_VALIDATE_IP) === false
                    && ! preg_match('/^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?)*$/', $host)) {
                    $fail(__('validation.regex', ['attribute' => $attribute]));

                    return;
                }
            }
        };
    }

    private function hostnameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $host = trim((string) $value);
            if ($host !== '' && filter_var($host, FILTER_VALIDATE_IP) === false
                && ! preg_match('/^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?)*$/', $host)) {
                $fail(__('validation.regex', ['attribute' => $attribute]));
            }
        };
    }

    private function pemContentRule(string $needle): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($needle): void {
            if (! $value instanceof \Illuminate\Http\UploadedFile) {
                return;
            }

            $contents = (string) @file_get_contents($value->getRealPath());
            if (! str_contains($contents, $needle)) {
                $fail(__('validation.regex', ['attribute' => $attribute]));
            }
        };
    }
}
