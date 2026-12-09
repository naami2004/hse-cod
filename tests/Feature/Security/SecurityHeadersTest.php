<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Security review, baseline: the headers required by spec §4.5 must be present
 * on public and authenticated responses, and the session cookie must keep its
 * HttpOnly / SameSite attributes.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_page_carries_the_required_security_headers(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertHeader('x-frame-options', 'SAMEORIGIN')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertHeader('referrer-policy', 'strict-origin-when-cross-origin')
            ->assertHeader('content-security-policy');
    }

    public function test_authenticated_pages_keep_the_security_headers(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertHeader('x-frame-options', 'SAMEORIGIN')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertHeader('referrer-policy', 'strict-origin-when-cross-origin');
    }

    public function test_the_content_security_policy_forbids_framing_and_plugins(): void
    {
        $policy = (string) $this->get(route('login'))->headers->get('content-security-policy');

        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
    }

    public function test_the_session_cookie_is_http_only_and_same_site(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }
}
