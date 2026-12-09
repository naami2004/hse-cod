<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Profile page: the labels come from `auth.profile.*`, and the password form
 * posts to a POST route (the previous `@method('PUT')` produced a 405).
 */
class ProfilePasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_profile_page_shows_the_translated_labels(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);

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

        $this->assertTrue(Hash::check('new-password-123', (string) $user->fresh()->password));
    }

    public function test_a_short_password_is_rejected(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password-123'),
        ]);

        $this->actingAs($user)
            ->from(route('profile.password.edit'))
            ->post(route('profile.password.update'), [
                'current_password' => 'old-password-123',
                'password' => 'short',
                'password_confirmation' => 'short',
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('old-password-123', (string) $user->fresh()->password));
    }
}
