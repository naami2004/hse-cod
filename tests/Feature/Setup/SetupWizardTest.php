<?php

namespace Tests\Feature\Setup;

use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\Setup\SetupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * First-run setup wizard (Docker image only).
 *
 * The gate is disabled by default under phpunit (SETUP_WIZARD_ENABLED=false
 * in phpunit.xml) so the pre-existing suite is unaffected; these tests turn
 * it back on explicitly. Only the AD-disabled path is exercised end to end:
 * no real LDAP or SMTP server is involved.
 */
class SetupWizardTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-setup-token';

    private const ADMIN_PASSWORD = 'SetupPass123';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cod.setup.enabled' => true,
            'cod.setup.token' => self::TOKEN,
            'cod.setup.allow_reset' => false,
        ]);
    }

    public function test_fresh_app_redirects_to_setup(): void
    {
        $this->get(route('login'))->assertRedirect(route('setup.index'));
        $this->get('/')->assertRedirect(route('setup.index'));
        $this->get('/cods')->assertRedirect(route('setup.index'));
    }

    public function test_the_wizard_skips_token_entry_when_a_token_exists(): void
    {
        // Simplified first-run UX: with a token resolvable (env/file), the
        // wizard opens directly on step 1 — no token to type.
        $this->get(route('setup.index'))
            ->assertRedirect(route('setup.step.show', ['step' => 'admin']));
        $this->assertTrue((bool) session('setup_verified'));

        // The token endpoint itself is retained for compatibility.
        $this->post(route('setup.token'), ['token' => 'wrong-token'])
            ->assertSessionHasErrors('token');

        $this->post(route('setup.token'), ['token' => self::TOKEN])
            ->assertRedirect(route('setup.step.show', ['step' => 'admin']));
        $this->assertTrue((bool) session('setup_verified'));
    }

    public function test_the_setup_token_is_resolved_from_the_persisted_app_key_file(): void
    {
        config(['cod.setup.token' => '']);

        $tokenFile = storage_path('app/setup_token.txt');
        $appKeyFile = storage_path('app/app_key.txt');
        $hadTokenFile = is_file($tokenFile);
        $originalToken = $hadTokenFile ? (string) file_get_contents($tokenFile) : null;
        $hadAppKeyFile = is_file($appKeyFile);
        $originalAppKey = $hadAppKeyFile ? (string) file_get_contents($appKeyFile) : null;

        try {
            if ($hadTokenFile) {
                unlink($tokenFile);
            }
            file_put_contents($appKeyFile, "APP_KEY=base64:dGVzdC1rZXk=\nSETUP_TOKEN=file-token-123\n");

            $this->assertSame('file-token-123', app(SetupService::class)->resolveToken());
        } finally {
            if ($hadAppKeyFile) {
                file_put_contents($appKeyFile, (string) $originalAppKey);
            } elseif (is_file($appKeyFile)) {
                unlink($appKeyFile);
            }
            if ($hadTokenFile) {
                file_put_contents($tokenFile, (string) $originalToken);
            }
        }
    }

    public function test_complete_flow_with_ad_disabled(): void
    {
        $this->verifyToken();

        // Step 1: local administrator. The draft must hold a hash, never the
        // plain password.
        $this->post(route('setup.step.store', ['step' => 'admin']), [
            'username' => 'SetupAdmin',
            'password' => self::ADMIN_PASSWORD,
            'password_confirmation' => self::ADMIN_PASSWORD,
        ])->assertRedirect(route('setup.step.show', ['step' => 'company']));

        $draft = (array) session('setup_wizard_draft');
        $this->assertSame('setupadmin', $draft['admin']['username'] ?? null);
        $this->assertNotSame(self::ADMIN_PASSWORD, $draft['admin']['password_hash'] ?? null);
        $this->assertTrue(Hash::check(self::ADMIN_PASSWORD, (string) ($draft['admin']['password_hash'] ?? '')));

        // Step 2: company / application names.
        $this->post(route('setup.step.store', ['step' => 'company']), [
            'company_name' => 'Acme',
            'app_name' => 'Tickets',
        ])->assertRedirect(route('setup.step.show', ['step' => 'ad']));

        // Step 3: AD left disabled (no ad_enabled checkbox value).
        $this->post(route('setup.step.store', ['step' => 'ad']), [])
            ->assertRedirect(route('setup.step.show', ['step' => 'network']));

        // Step 4: plain HTTP.
        $this->post(route('setup.step.store', ['step' => 'network']), [
            'mode' => 'http',
        ])->assertRedirect(route('setup.step.show', ['step' => 'smtp']));

        // Step 5: SMTP left empty.
        $this->post(route('setup.step.store', ['step' => 'smtp']), [])
            ->assertRedirect(route('setup.step.show', ['step' => 'summary']));

        // Step 6: summary confirm commits everything.
        $this->get(route('setup.step.show', ['step' => 'summary']))
            ->assertOk()
            ->assertViewHas('draft', fn (mixed $draft): bool => is_array($draft)
                && ($draft['company']['company_name'] ?? null) === 'Acme'
                && ($draft['company']['app_name'] ?? null) === 'Tickets');

        $this->post(route('setup.complete'), ['confirm' => '1'])
            ->assertRedirect(route('login'));

        $this->assertSame('1', (string) AppSetting::getValue('setup_completed'));
        $this->assertSame('Acme', AppSetting::getValue(AppSetting::KEY_COMPANY_NAME));
        $this->assertSame('Tickets', AppSetting::getValue(AppSetting::KEY_APP_NAME));
        $this->assertSame('0', (string) AppSetting::getValue('ad_enabled'));

        $admin = User::query()->where('username', 'setupadmin')->first();
        $this->assertNotNull($admin);
        $this->assertTrue((bool) $admin->is_local_admin);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue(Hash::check(self::ADMIN_PASSWORD, (string) $admin->password));

        $this->assertNull(session('setup_wizard_draft'));
        $this->assertFalse((bool) session('setup_verified'));

        // The wizard is locked once setup is complete...
        $this->get(route('setup.index'))->assertNotFound();

        // ...and the new local administrator can sign in.
        $this->post(route('login.store'), [
            'username' => 'setupadmin',
            'password' => self::ADMIN_PASSWORD,
        ])->assertRedirect(route('home'));
    }

    public function test_ad_test_connection_branch_validates_fields(): void
    {
        $this->verifyToken();

        $this->post(route('setup.step.store', ['step' => 'admin']), [
            'username' => 'setupadmin',
            'password' => self::ADMIN_PASSWORD,
            'password_confirmation' => self::ADMIN_PASSWORD,
        ])->assertRedirect(route('setup.step.show', ['step' => 'company']));

        // action=test-ad with an empty directory host list must fail
        // validation, never touch the network and never complete setup.
        $this->post(route('setup.step.store', ['step' => 'ad']), [
            'action' => 'test-ad',
            'ad_enabled' => '1',
            'dc_hosts' => '',
            'port' => 636,
            'security_mode' => 'ldaps',
            'base_dn' => 'DC=example,DC=local',
            'bind_dn' => 'CN=svc,DC=example,DC=local',
            'bind_password' => 'whatever123',
        ])->assertSessionHasErrors('dc_hosts');

        $this->assertSame('0', (string) AppSetting::getValue('setup_completed', '0'));
    }

    public function test_setup_token_is_unavailable_without_any_source(): void
    {
        config([
            'cod.setup.token' => null,
            'cod.setup.token_file' => storage_path('app/setup-token-absent-in-tests.txt'),
        ]);

        // The entrypoint-generated app_key.txt fallback must also be absent.
        $appKeyFile = storage_path('app/app_key.txt');
        $appKeyBackup = $appKeyFile.'.bak-test';
        $movedAppKey = false;
        if (is_file($appKeyFile)) {
            rename($appKeyFile, $appKeyBackup);
            $movedAppKey = true;
        }

        try {
            $this->get(route('setup.index'))
                ->assertOk()
                ->assertViewIs('setup.token')
                ->assertViewHas('tokenUnavailable', true);

            $this->post(route('setup.token'), ['token' => 'anything'])
                ->assertSessionHasErrors('token');
            $this->assertFalse((bool) session('setup_verified'));
        } finally {
            if ($movedAppKey && is_file($appKeyBackup)) {
                rename($appKeyBackup, $appKeyFile);
            }
        }
    }

    public function test_reset_env_unlocks_the_wizard_after_completion(): void
    {
        $this->completeSetupWithAdDisabled();

        $this->get(route('setup.index'))->assertNotFound();

        config(['cod.setup.allow_reset' => true]);

        // Completion cleared the verified flag, but a token still resolves,
        // so the wizard re-opens directly on step 1 (no token entry).
        $this->get(route('setup.index'))
            ->assertRedirect(route('setup.step.show', ['step' => 'admin']));
    }

    private function verifyToken(): void
    {
        $this->post(route('setup.token'), ['token' => self::TOKEN])
            ->assertRedirect(route('setup.step.show', ['step' => 'admin']));
    }

    private function completeSetupWithAdDisabled(): void
    {
        $this->verifyToken();

        $this->post(route('setup.step.store', ['step' => 'admin']), [
            'username' => 'setupadmin',
            'password' => self::ADMIN_PASSWORD,
            'password_confirmation' => self::ADMIN_PASSWORD,
        ]);
        $this->post(route('setup.step.store', ['step' => 'company']), [
            'company_name' => 'Acme',
            'app_name' => 'Tickets',
        ]);
        $this->post(route('setup.step.store', ['step' => 'ad']), []);
        $this->post(route('setup.step.store', ['step' => 'network']), ['mode' => 'http']);
        $this->post(route('setup.step.store', ['step' => 'smtp']), []);
        $this->post(route('setup.complete'), ['confirm' => '1'])
            ->assertRedirect(route('login'));
    }
}
