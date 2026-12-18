<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Profile page: the labels come from `auth.profile.*`, and the password form
 * posts to a POST route (the previous `@method('PUT')` produced a 405).
 *
 * SEC-31: a password change must verify the current password, require at
 * least 12 characters for the new password, refuse directory (AD) accounts
 * whose local hash login ignores, rotate the remember token and audit the
 * change without ever logging password material.
 */
class ProfilePasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_profile_page_shows_the_translated_labels(): void
    {
        $user = User::factory()->create(['locale' => 'fr', 'ad_guid' => null]);

        $this->actingAs($user)
            ->get(route('profile.password.edit'))
            ->assertOk()
            ->assertSee('Profil utilisateur')
            ->assertSee('Mot de passe actuel')
            ->assertSee('Confirmer le nouveau mot de passe');
    }

    public function test_a_user_can_change_the_password(): void
    {
        $user = User::factory()->create([
            'ad_guid' => null,
            'password' => Hash::make('old-password-123'),
            'remember_token' => 'initial-remember-token',
        ]);

        $this->actingAs($user)
            ->post(route('profile.password.update'), [
                'current_password' => 'old-password-123',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('new-password-123', (string) $fresh->password));
        $this->assertNotSame('initial-remember-token', $fresh->remember_token);
        $this->assertNotEmpty($fresh->remember_token);

        $audit = AuditLog::query()
            ->where('action', 'profile.password.changed')
            ->where('actor_user_id', $user->getKey())
            ->first();

        $this->assertNotNull($audit, 'Expected a profile.password.changed audit row.');
        $this->assertSame($user->getKey(), $audit->auditable_id);
        $this->assertSame(['username' => $user->username], $audit->new_values);

        $payload = json_encode([
            'old_values' => $audit->old_values,
            'new_values' => $audit->new_values,
        ]);
        $this->assertStringNotContainsString('old-password-123', (string) $payload);
        $this->assertStringNotContainsString('new-password-123', (string) $payload);
        $this->assertStringNotContainsString((string) $fresh->password, (string) $payload);
    }

    public function test_a_wrong_current_password_is_rejected_and_the_hash_is_unchanged(): void
    {
        $user = User::factory()->create([
            'ad_guid' => null,
            'password' => Hash::make('old-password-123'),
        ]);
        $originalHash = (string) $user->password;

        $this->actingAs($user)
            ->from(route('profile.password.edit'))
            ->post(route('profile.password.update'), [
                'current_password' => 'not-the-current-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame($originalHash, (string) $user->fresh()->password);
        $this->assertSame(0, AuditLog::query()->where('action', 'profile.password.changed')->count());
    }

    public function test_a_short_password_is_rejected(): void
    {
        $user = User::factory()->create([
            'ad_guid' => null,
            'password' => Hash::make('old-password-123'),
        ]);

        // 10 characters: accepted by the old min:8 rule, rejected by min:12.
        $this->actingAs($user)
            ->from(route('profile.password.edit'))
            ->post(route('profile.password.update'), [
                'current_password' => 'old-password-123',
                'password' => 'new-pass-1',
                'password_confirmation' => 'new-pass-1',
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('old-password-123', (string) $user->fresh()->password));
    }

    public function test_a_directory_account_cannot_use_the_profile_password_form(): void
    {
        $user = User::factory()->create([
            'ad_guid' => (string) Str::uuid(),
            'is_local_admin' => false,
            'password' => Hash::make('old-password-123'),
            'remember_token' => 'initial-remember-token',
        ]);
        $originalHash = (string) $user->password;

        $this->actingAs($user)
            ->get(route('profile.password.edit'))
            ->assertForbidden();

        $this->actingAs($user)
            ->from(route('profile.password.edit'))
            ->post(route('profile.password.update'), [
                'current_password' => 'old-password-123',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertForbidden();

        $fresh = $user->fresh();
        $this->assertSame($originalHash, (string) $fresh->password);
        $this->assertSame('initial-remember-token', $fresh->remember_token);
        $this->assertSame(0, AuditLog::query()->where('action', 'profile.password.changed')->count());
    }
}
