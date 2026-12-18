<?php

namespace Tests\Feature\Security;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\AbstractHandler;
use Monolog\Handler\AbstractSyslogHandler;
use Monolog\Handler\SyslogHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use RuntimeException;
use Tests\TestCase;

/**
 * AUTH-ONLY syslog security forwarding (study §2.1 reduced catalogue, §4, §6).
 *
 * Only three actions may ever be forwarded: auth.login.succeeded (notice),
 * auth.login.failed (warning) and profile.password.changed (notice). The
 * audit_logs row stays the source of truth; the security channel is disabled
 * by default and a broken channel must never break the audit write or the
 * business operation.
 */
class SyslogForwardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_security_channel_is_disabled_by_default_with_safe_defaults(): void
    {
        // Boot config on prod may legitimately have the env gate ON
        // (activated there), so assert the disabled-by-default contract on a
        // fresh load of config/logging.php with the gate forced off.
        $channel = $this->loadSecurityChannelFromConfigFile(false);

        $this->assertIsArray($channel, 'The security channel must exist in config/logging.php.');
        $this->assertFalse((bool) ($channel['enabled'] ?? true), 'Syslog forwarding must be disabled by default.');
        $this->assertSame('local0', $channel['facility'] ?? null);
        $this->assertSame('info', $channel['level'] ?? null);
    }

    public function test_the_enabled_security_channel_uses_the_hse_cod_syslog_ident(): void
    {
        // D1: the rsyslog rule matches on programname `hse-cod`, which is the
        // syslog ident sent via openlog(). Laravel's `syslog` driver derives
        // that ident from app.name (g-t-f-t-h-s-e--c-o-d), so the enabled
        // channel must pin ident `hse-cod` explicitly. Prove it on the
        // actually-resolved Monolog handler (reflection on the ident the
        // handler passes to openlog()), not on a config string alone.
        $previousChannel = config('logging.channels.security');

        try {
            $channel = $this->loadSecurityChannelFromConfigFile(true);
            $this->assertIsArray($channel, 'The security channel must exist in config/logging.php.');
            $this->assertTrue((bool) ($channel['enabled'] ?? false), 'With the env gate on, the security channel must be enabled.');
            $this->assertSame('local0', $channel['facility'] ?? null);

            config(['logging.channels.security' => $channel]);
            app(LogManager::class)->forgetChannel('security');

            $handlers = Log::channel('security')->getLogger()->getHandlers();
            $this->assertCount(1, $handlers);
            $handler = $handlers[0];
            $this->assertInstanceOf(SyslogHandler::class, $handler, 'The enabled security channel must resolve to a Monolog SyslogHandler.');

            $identProperty = new \ReflectionProperty(SyslogHandler::class, 'ident');
            $identProperty->setAccessible(true);
            $this->assertSame('hse-cod', $identProperty->getValue($handler), 'Syslog ident (rsyslog $programname) must be hse-cod.');

            $facilityProperty = new \ReflectionProperty(AbstractSyslogHandler::class, 'facility');
            $facilityProperty->setAccessible(true);
            $this->assertSame(LOG_LOCAL0, $facilityProperty->getValue($handler));
        } finally {
            config(['logging.channels.security' => $previousChannel]);
            app(LogManager::class)->forgetChannel('security');
        }
    }

    /**
     * Load config/logging.php fresh with the syslog env gate forced on/off
     * and return its `security` channel. Restores the process env afterwards;
     * the already-booted application config is left untouched.
     *
     * @return mixed
     */
    private function loadSecurityChannelFromConfigFile(bool $envEnabled)
    {
        $previousServer = $_SERVER['HSE_SECURITY_SYSLOG_ENABLED'] ?? null;
        $previousEnv = $_ENV['HSE_SECURITY_SYSLOG_ENABLED'] ?? null;
        $value = $envEnabled ? 'true' : 'false';
        $_SERVER['HSE_SECURITY_SYSLOG_ENABLED'] = $value;
        $_ENV['HSE_SECURITY_SYSLOG_ENABLED'] = $value;
        putenv('HSE_SECURITY_SYSLOG_ENABLED='.$value);

        try {
            $freshConfig = require config_path('logging.php');

            return $freshConfig['channels']['security'] ?? null;
        } finally {
            if ($previousServer === null) {
                unset($_SERVER['HSE_SECURITY_SYSLOG_ENABLED']);
            } else {
                $_SERVER['HSE_SECURITY_SYSLOG_ENABLED'] = $previousServer;
            }
            if ($previousEnv === null) {
                unset($_ENV['HSE_SECURITY_SYSLOG_ENABLED']);
            } else {
                $_ENV['HSE_SECURITY_SYSLOG_ENABLED'] = $previousEnv;
            }
            putenv($previousEnv === null ? 'HSE_SECURITY_SYSLOG_ENABLED' : 'HSE_SECURITY_SYSLOG_ENABLED='.$previousEnv);
        }
    }

    public function test_a_successful_login_writes_an_audit_row_and_forwards_a_notice(): void
    {
        $handler = $this->captureSecurityChannel(enabled: true);
        $admin = User::factory()->localAdmin()->create(['username' => 'admin.local']);

        $this->post(route('login.store'), [
            'username' => 'admin.local',
            'password' => 'password',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($admin);

        $audit = AuditLog::query()->where('action', 'auth.login.succeeded')->first();
        $this->assertNotNull($audit, 'Expected an auth.login.succeeded audit row.');
        $this->assertSame($admin->getKey(), $audit->actor_user_id);
        $this->assertSame('admin.local', $audit->new_values['username'] ?? null);
        $this->assertStringNotContainsString('password', (string) json_encode($audit->new_values));

        $this->assertCount(1, $handler->records);
        $this->assertSame(Level::Notice, $handler->records[0]->level);
        $message = $handler->records[0]->message;
        $this->assertStringStartsWith('hse-cod security ', $message);
        $this->assertStringContainsString('event="auth.login.succeeded"', $message);
        $this->assertStringContainsString('actor="admin.local"', $message);
        $this->assertStringContainsString('actor_id="'.$admin->getKey().'"', $message);
        $this->assertStringContainsString('username="admin.local"', $message);
        $this->assertStringContainsString('result="granted"', $message);
        $this->assertStringNotContainsString('reason=', $message);
        $this->assertMatchesRegularExpression('/timestamp="\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}.*Z"/', $message);
    }

    public function test_a_failed_login_writes_an_audit_row_and_forwards_a_warning(): void
    {
        $handler = $this->captureSecurityChannel(enabled: true);
        User::factory()->create([
            'username' => 'alice.bad',
            'ad_guid' => null,
            'password' => Hash::make('correct-password-123'),
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'username' => 'ALICE.Bad',
                'password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('username');

        $this->assertGuest();

        $audit = AuditLog::query()->where('action', 'auth.login.failed')->first();
        $this->assertNotNull($audit, 'Expected an auth.login.failed audit row.');
        $this->assertNull($audit->actor_user_id);
        $this->assertSame('alice.bad', $audit->new_values['username'] ?? null);
        $this->assertSame('invalid_credentials', $audit->new_values['reason'] ?? null);
        $this->assertStringNotContainsString('wrong-password', (string) json_encode($audit->new_values));

        $this->assertCount(1, $handler->records);
        $this->assertSame(Level::Warning, $handler->records[0]->level);
        $message = $handler->records[0]->message;
        $this->assertStringContainsString('event="auth.login.failed"', $message);
        $this->assertStringContainsString('actor="anonymous"', $message);
        $this->assertStringContainsString('actor_id="-"', $message);
        $this->assertStringContainsString('username="alice.bad"', $message);
        $this->assertStringContainsString('reason="invalid_credentials"', $message);
        $this->assertStringContainsString('result="denied"', $message);
    }

    public function test_a_password_change_forwards_a_notice(): void
    {
        $handler = $this->captureSecurityChannel(enabled: true);
        $user = User::factory()->create([
            'username' => 'carol.local',
            'ad_guid' => null,
            'password' => Hash::make('old-password-123'),
        ]);

        $this->actingAs($user)
            ->post(route('profile.password.update'), [
                'current_password' => 'old-password-123',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        // The audit row itself is already asserted by ProfilePasswordTest
        // (SEC-31); here we assert only the syslog forwarding of that event.
        $this->assertSame(1, AuditLog::query()->where('action', 'profile.password.changed')->count());

        $this->assertCount(1, $handler->records);
        $this->assertSame(Level::Notice, $handler->records[0]->level);
        $message = $handler->records[0]->message;
        $this->assertStringContainsString('event="profile.password.changed"', $message);
        $this->assertStringContainsString('actor="carol.local"', $message);
        $this->assertStringContainsString('username="carol.local"', $message);
        $this->assertStringContainsString('result="success"', $message);
        $this->assertStringNotContainsString('new-password-123', $message);
        $this->assertStringNotContainsString('old-password-123', $message);
    }

    public function test_a_non_catalogue_action_is_never_forwarded(): void
    {
        $handler = $this->captureSecurityChannel(enabled: true);
        $user = User::factory()->create();

        $this->app->make(AuditLogger::class)->log(
            'cod.created',
            null,
            $user,
            null,
            ['username' => $user->username],
            $this->requestFromIp('203.0.113.9'),
        );

        $this->assertSame(1, AuditLog::query()->where('action', 'cod.created')->count());
        $this->assertCount(0, $handler->records, 'Non-catalogue actions must not be forwarded.');
    }

    public function test_nothing_is_forwarded_when_the_channel_is_disabled(): void
    {
        $handler = $this->captureSecurityChannel(enabled: false);
        $user = User::factory()->create();

        $this->app->make(AuditLogger::class)->log(
            'auth.login.failed',
            null,
            null,
            null,
            ['username' => 'bob', 'reason' => 'invalid_credentials'],
            $this->requestFromIp('203.0.113.9'),
        );

        $this->assertSame(1, AuditLog::query()->where('action', 'auth.login.failed')->count());
        $this->assertCount(0, $handler->records, 'A disabled security channel must emit nothing.');
    }

    public function test_session_and_secret_material_never_reach_the_forwarded_line(): void
    {
        $handler = $this->captureSecurityChannel(enabled: true);
        $user = User::factory()->create(['username' => 'dave.user']);

        $this->app->make(AuditLogger::class)->log(
            'auth.login.succeeded',
            $user,
            $user,
            ['password' => 'old-secret-value'],
            [
                'username' => 'dave.user',
                'session_id' => 'SECRET-SESSION-ID',
                'password' => 'SECRET-PASSWORD',
                'remember_token' => 'SECRET-REMEMBER-TOKEN',
                'ad_guid' => 'SECRET-AD-GUID',
                'setting_value' => 'SECRET-SETTING-VALUE',
                'token' => 'SECRET-TOKEN',
            ],
            $this->requestFromIp('203.0.113.9'),
        );

        $this->assertCount(1, $handler->records);
        $message = $handler->records[0]->message;
        foreach (['SECRET-SESSION-ID', 'SECRET-PASSWORD', 'SECRET-REMEMBER-TOKEN', 'SECRET-AD-GUID', 'SECRET-SETTING-VALUE', 'SECRET-TOKEN', 'old-secret-value', 'session_id', 'ad_guid', 'remember_token'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $message);
        }
        $this->assertStringContainsString('username="dave.user"', $message);
        $this->assertStringContainsString('ip="203.0.113.9"', $message);
    }

    public function test_crlf_quotes_and_control_characters_are_sanitised_to_one_line(): void
    {
        $handler = $this->captureSecurityChannel(enabled: true);
        $user = User::factory()->create(['username' => 'eve']);

        $evil = "eve\r\nforged=1\"x\\y\x01\x7F".str_repeat('a', 200);

        $this->app->make(AuditLogger::class)->log(
            'auth.login.failed',
            null,
            null,
            null,
            ['username' => $evil],
            $this->requestFromIp('203.0.113.9'),
        );

        $this->assertCount(1, $handler->records);
        $message = $handler->records[0]->message;
        $this->assertStringNotContainsString("\r", $message);
        $this->assertStringNotContainsString("\n", $message);
        $this->assertStringNotContainsString('forged=1"', $message);
        $this->assertStringNotContainsString('\\y', $message);
        // Every field is quoted exactly once: no quote breakout from values.
        $this->assertSame(0, substr_count($message, '"') % 2);
        $this->assertLessThanOrEqual(900, strlen($message));
        // The variable field is capped (100 chars) rather than the full line.
        $this->assertStringNotContainsString(str_repeat('a', 150), $message);
        $this->assertSame($user->username, 'eve'); // factory sanity, keeps $user used
    }

    public function test_utf8_usernames_are_kept_in_the_forwarded_line(): void
    {
        $handler = $this->captureSecurityChannel(enabled: true);

        $this->app->make(AuditLogger::class)->log(
            'auth.login.failed',
            null,
            null,
            null,
            ['username' => 'أحمد.inspector'],
            $this->requestFromIp('203.0.113.9'),
        );

        $this->assertCount(1, $handler->records);
        $this->assertStringContainsString('username="أحمد.inspector"', $handler->records[0]->message);
    }

    public function test_nothing_is_forwarded_when_the_env_gate_is_on_but_the_setting_is_off(): void
    {
        $handler = $this->captureSecurityChannel(enabled: true);
        $this->setSyslogSettingEnabled(false);

        $this->app->make(AuditLogger::class)->log(
            'auth.login.failed',
            null,
            null,
            null,
            ['username' => 'bob', 'reason' => 'invalid_credentials'],
            $this->requestFromIp('203.0.113.9'),
        );

        $this->assertSame(1, AuditLog::query()->where('action', 'auth.login.failed')->count());
        $this->assertCount(0, $handler->records, 'The syslog_enabled setting must gate forwarding even when the env kill-switch is on.');
    }

    public function test_nothing_is_forwarded_when_the_setting_is_on_but_the_env_gate_is_off(): void
    {
        $handler = $this->captureSecurityChannel(enabled: false);
        $this->setSyslogSettingEnabled(true);

        $this->app->make(AuditLogger::class)->log(
            'auth.login.failed',
            null,
            null,
            null,
            ['username' => 'bob', 'reason' => 'invalid_credentials'],
            $this->requestFromIp('203.0.113.9'),
        );

        $this->assertSame(1, AuditLog::query()->where('action', 'auth.login.failed')->count());
        $this->assertCount(0, $handler->records, 'The env kill-switch must gate forwarding even when the syslog_enabled setting is on.');
    }

    public function test_a_throwing_security_channel_never_breaks_the_audit_write_or_login(): void
    {
        config(['logging.channels.security.enabled' => true]);
        $this->setSyslogSettingEnabled(true);
        $this->attachToSecurityChannel(new ThrowingHandler);
        $admin = User::factory()->localAdmin()->create(['username' => 'admin.local']);

        $this->post(route('login.store'), [
            'username' => 'admin.local',
            'password' => 'password',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($admin);
        $this->assertSame(1, AuditLog::query()->where('action', 'auth.login.succeeded')->count());
    }

    /**
     * Point the `security` channel at a collecting handler (replacing the
     * syslog/null handler entirely, so no real socket is ever touched) and
     * flip the enabled flag the forwarder checks.
     */
    private function captureSecurityChannel(bool $enabled): CollectingHandler
    {
        config(['logging.channels.security.enabled' => $enabled]);
        $this->setSyslogSettingEnabled($enabled);

        $handler = new CollectingHandler;
        $this->attachToSecurityChannel($handler);

        return $handler;
    }

    private function setSyslogSettingEnabled(bool $enabled): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_SYSLOG_ENABLED],
            ['value' => $enabled ? '1' : '0', 'type' => 'string'],
        );
    }

    private function attachToSecurityChannel(AbstractHandler $handler): void
    {
        // Log::channel() returns Laravel's Illuminate\Log\Logger wrapper;
        // the Monolog logger underneath carries the actual handlers.
        $logger = Log::channel('security')->getLogger();
        $this->assertInstanceOf(Logger::class, $logger, 'The security channel must resolve to a Monolog logger.');
        $logger->setHandlers([$handler]);
    }

    private function requestFromIp(string $ip): Request
    {
        return Request::create('/', 'POST', [], [], [], ['REMOTE_ADDR' => $ip]);
    }
}

/** In-memory Monolog handler used to capture forwarded security records. */
final class CollectingHandler extends AbstractHandler
{
    /** @var list<LogRecord> */
    public array $records = [];

    public function isHandling(LogRecord $record): bool
    {
        return true;
    }

    public function handle(LogRecord $record): bool
    {
        $this->records[] = $record;

        return true;
    }
}

/** Monolog handler that always throws, simulating a broken security channel. */
final class ThrowingHandler extends AbstractHandler
{
    public function isHandling(LogRecord $record): bool
    {
        return true;
    }

    public function handle(LogRecord $record): bool
    {
        throw new RuntimeException('Simulated broken syslog channel.');
    }
}
