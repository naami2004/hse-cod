<?php

namespace Tests\Feature\Security;

use App\Models\Cod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Security review, authorisation: the role matrix and the local administrator
 * guards must be enforced server-side, not hidden in the interface (spec §7.1,
 * §8.3, §8.9).
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_from_the_admin_area(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    }

    public function test_a_regular_user_is_forbidden_from_every_admin_page(): void
    {
        $user = User::factory()->create();

        foreach ([
            route('admin.dashboard'),
            route('admin.users.index'),
            route('admin.settings.index'),
            route('admin.cod-types.index'),
            route('admin.departments.index'),
            route('admin.laureates.index'),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_a_regular_user_cannot_mutate_administration_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('admin.settings.update'), [])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.departments.store'), [])
            ->assertForbidden();
    }

    public function test_a_regular_user_cannot_use_the_hse_workflow_endpoints(): void
    {
        $user = User::factory()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($user)
            ->post(route('cods.status.transition', $cod), [])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('cods.assign-department', $cod), [])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('cods.close', $cod), [])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('cods.department-link.store', $cod))
            ->assertForbidden();
    }

    public function test_an_inspector_is_forbidden_from_the_admin_area(): void
    {
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($inspector)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($inspector)->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_the_local_administrator_cannot_be_deactivated_through_the_admin_route(): void
    {
        $admin = User::factory()->admin()->create();
        $localAdmin = User::factory()->localAdmin()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.active', $localAdmin))
            ->assertStatus(422);

        $this->assertTrue($localAdmin->fresh()->is_active);
    }

    public function test_an_administrator_cannot_deactivate_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.active', $admin))
            ->assertStatus(422);

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_a_blocked_user_loses_access_immediately(): void
    {
        $user = User::factory()->create();
        User::query()->whereKey($user->getKey())->update(['is_active' => false]);

        $this->actingAs($user->fresh())
            ->get(route('home'))
            ->assertRedirect(route('login'));
    }
}
