<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `hse:ad-check` never performs a network call when the LDAP configuration is
 * incomplete, and it never echoes the service password.
 */
class AdCheckCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fails_cleanly_when_the_ldap_configuration_is_missing(): void
    {
        $this->emptyLdapConfiguration();

        $this->artisan('hse:ad-check')
            ->expectsOutputToContain('missing LDAP_HOST, LDAP_BASE_DN, LDAP_USERNAME, LDAP_PASSWORD')
            ->assertExitCode(1);
    }

    public function test_it_never_prints_the_ldap_password(): void
    {
        $this->emptyLdapConfiguration();
        config(['ldap.connections.default.password' => 'sentinel-password-must-not-leak']);

        $this->artisan('hse:ad-check')
            ->doesntExpectOutputToContain('sentinel-password-must-not-leak')
            ->assertExitCode(1);
    }

    public function test_json_mode_returns_one_object_and_fails_on_missing_configuration(): void
    {
        $this->emptyLdapConfiguration();

        $this->artisan('hse:ad-check', ['--json' => true])
            ->expectsOutputToContain('"ok": false')
            ->assertExitCode(1);
    }

    private function emptyLdapConfiguration(): void
    {
        config([
            'ldap.connections.default.hosts' => [],
            'ldap.connections.default.base_dn' => null,
            'ldap.connections.default.username' => null,
            'ldap.connections.default.password' => null,
        ]);
    }
}
