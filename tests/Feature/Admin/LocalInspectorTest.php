<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Local HSE inspectors: admin-managed users rows with role hse_inspector,
 * ad_guid null, is_local_admin false and a local password (no migration).
 * Directory (AD) accounts are never given a local password through these
 * routes: the reset endpoints refuse anyone who is not a local inspector.
 */
class LocalInspectorTest extends TestCase
{
    use RefreshDatabase;

    private string $password = 'LocalInspector123!';

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'username' => 'loc.inspector',
            'display_name' => 'Local Inspector',
            'email' => 'loc.inspector@example.com',
            'department_id' => Department::query()->where('code', 'MN')->value('id'),
            'password' => $this->password,
            'password_confirmation' => $this->password,
        ], $overrides);
    }

    public function test_an_admin_can_create_a_local_inspector(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.users.local-inspectors.store'), $this->validPayload([
                'username' => 'Loc.Inspector',
            ]))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $user = User::query()->where('username', 'loc.inspector')->sole();

        $this->assertSame(UserRole::HseInspector, $user->role);
        $this->assertNull($user->ad_guid);
        $this->assertFalse($user->is_local_admin);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->isLocalInspector());
        $this->assertTrue(Hash::check($this->password, $user->password));

        $audit = AuditLog::query()
            ->where('action', 'admin.users.local_inspector.created')
            ->where('auditable_id', $user->getKey())
            ->sole();

        $this->assertSame($admin->getKey(), $audit->actor_user_id);
        $this->assertSame('loc.inspector', $audit->new_values['username'] ?? null);
        $this->assertSame('loc.inspector@example.com', $audit->new_values['email'] ?? null);
        $this->assertSame('hse_inspector', $audit->new_values['role'] ?? null);
        $this->assertArrayNotHasKey('password', $audit->new_values ?? []);
        $this->assertStringNotContainsString($this->password, (string) json_encode($audit->new_values));
        $this->assertStringNotContainsString($this->password, (string) json_encode($audit->old_values));
    }

    public function test_a_local_inspector_requires_a_valid_email(): void
    {
        $admin = User::factory()->admin()->create();
        $before = User::query()->count();

        $this->actingAs($admin)
            ->from(route('admin.users.local-inspectors.create'))
            ->post(route('admin.users.local-inspectors.store'), $this->validPayload([
                'email' => 'not-an-email',
            ]))
            ->assertRedirect(route('admin.users.local-inspectors.create'))
            ->assertSessionHasErrors('email');

        $payload = $this->validPayload();
        unset($payload['email']);

        $this->actingAs($admin)
            ->from(route('admin.users.local-inspectors.create'))
            ->post(route('admin.users.local-inspectors.store'), $payload)
            ->assertRedirect(route('admin.users.local-inspectors.create'))
            ->assertSessionHasErrors('email');

        $this->assertSame($before, User::query()->count());
    }

    public function test_a_local_inspector_username_must_be_unique_case_insensitively(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['username' => 'existingad']);
        $before = User::query()->count();

        $this->actingAs($admin)
            ->from(route('admin.users.local-inspectors.create'))
            ->post(route('admin.users.local-inspectors.store'), $this->validPayload([
                'username' => 'ExistingAD',
                'email' => 'other@example.com',
            ]))
            ->assertRedirect(route('admin.users.local-inspectors.create'))
            ->assertSessionHasErrors('username');

        $this->assertSame($before, User::query()->count());
    }

    public function test_a_local_inspector_password_must_be_long_enough_and_confirmed(): void
    {
        $admin = User::factory()->admin()->create();
        $before = User::query()->count();

        $this->actingAs($admin)
            ->from(route('admin.users.local-inspectors.create'))
            ->post(route('admin.users.local-inspectors.store'), $this->validPayload([
                'password' => 'short',
                'password_confirmation' => 'short',
            ]))
            ->assertRedirect(route('admin.users.local-inspectors.create'))
            ->assertSessionHasErrors('password');

        $this->actingAs($admin)
            ->from(route('admin.users.local-inspectors.create'))
            ->post(route('admin.users.local-inspectors.store'), $this->validPayload([
                'password_confirmation' => 'DifferentPassword123!',
            ]))
            ->assertRedirect(route('admin.users.local-inspectors.create'))
            ->assertSessionHasErrors('password');

        $this->assertSame($before, User::query()->count());
    }

    public function test_an_admin_can_open_the_create_local_inspector_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.users.local-inspectors.create'))
            ->assertOk()
            ->assertViewHas('departments');
    }

    public function test_a_created_local_inspector_can_sign_in_with_the_local_password(): void
    {
        $inspector = User::factory()->localInspector()->create([
            'username' => 'loc.inspector',
            'email' => 'loc.inspector@example.com',
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'username' => 'Loc.Inspector',
                'password' => 'password',
            ])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($inspector);
    }

    public function test_a_local_inspector_with_a_wrong_password_cannot_sign_in(): void
    {
        User::factory()->localInspector()->create([
            'username' => 'loc.inspector',
            'email' => 'loc.inspector@example.com',
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'username' => 'loc.inspector',
                'password' => 'wrong-password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_an_inactive_local_inspector_cannot_sign_in(): void
    {
        User::factory()->localInspector()->inactive()->create([
            'username' => 'loc.inspector',
            'email' => 'loc.inspector@example.com',
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'username' => 'loc.inspector',
                'password' => 'password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_an_admin_can_open_the_password_reset_page_for_a_local_inspector(): void
    {
        $admin = User::factory()->admin()->create();
        $inspector = User::factory()->localInspector()->create();

        $this->actingAs($admin)
            ->get(route('admin.users.password-reset.edit', $inspector))
            ->assertOk()
            ->assertViewHas('user');
    }

    public function test_an_admin_can_reset_a_local_inspector_password(): void
    {
        $admin = User::factory()->admin()->create();
        $inspector = User::factory()->localInspector()->create();
        $oldToken = $inspector->remember_token;

        $this->actingAs($admin)
            ->post(route('admin.users.password-reset.update', $inspector), [
                'password' => $this->password,
                'password_confirmation' => $this->password,
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $fresh = $inspector->fresh();

        $this->assertTrue(Hash::check($this->password, $fresh->password));
        $this->assertFalse(Hash::check('password', $fresh->password));
        $this->assertNotSame($oldToken, $fresh->remember_token);

        $audit = AuditLog::query()
            ->where('action', 'admin.users.local_inspector.password.reset')
            ->where('auditable_id', $inspector->getKey())
            ->sole();

        $this->assertSame($admin->getKey(), $audit->actor_user_id);
        $this->assertSame($inspector->username, $audit->new_values['username'] ?? null);
        $this->assertArrayNotHasKey('password', $audit->new_values ?? []);
        $this->assertStringNotContainsString($this->password, (string) json_encode($audit->new_values));
        $this->assertStringNotContainsString((string) $fresh->password, (string) json_encode($audit->new_values));
    }

    public function test_password_reset_is_forbidden_for_directory_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $targets = [
            User::factory()->inspector()->create(),
            User::factory()->create(),
        ];

        foreach ($targets as $target) {
            $this->assertNotEmpty($target->ad_guid);
            $this->assertFalse($target->isLocalInspector());

            $this->actingAs($admin)
                ->get(route('admin.users.password-reset.edit', $target))
                ->assertForbidden();

            $this->actingAs($admin)
                ->post(route('admin.users.password-reset.update', $target), [
                    'password' => $this->password,
                    'password_confirmation' => $this->password,
                ])
                ->assertForbidden();

            $this->assertNull($target->fresh()->password);
        }

        $this->assertSame(0, AuditLog::query()
            ->where('action', 'admin.users.local_inspector.password.reset')
            ->count());
    }

    public function test_password_reset_is_forbidden_for_a_local_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $localAdmin = User::factory()->localAdmin()->create();
        $oldHash = $localAdmin->password;

        $this->assertFalse($localAdmin->isLocalInspector());

        $this->actingAs($admin)
            ->get(route('admin.users.password-reset.edit', $localAdmin))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.users.password-reset.update', $localAdmin), [
                'password' => $this->password,
                'password_confirmation' => $this->password,
            ])
            ->assertForbidden();

        $this->assertSame($oldHash, $localAdmin->fresh()->password);
        $this->assertTrue(Hash::check('password', $localAdmin->fresh()->password));
    }

    public function test_an_inspector_cannot_create_a_local_inspector(): void
    {
        $inspector = User::factory()->inspector()->create();
        $before = User::query()->count();

        $this->actingAs($inspector)
            ->get(route('admin.users.local-inspectors.create'))
            ->assertForbidden();

        $this->actingAs($inspector)
            ->post(route('admin.users.local-inspectors.store'), $this->validPayload())
            ->assertForbidden();

        $this->assertSame($before, User::query()->count());
    }

    public function test_a_guest_is_redirected_from_local_inspector_creation(): void
    {
        $this->get(route('admin.users.local-inspectors.create'))
            ->assertRedirect(route('login'));

        $this->post(route('admin.users.local-inspectors.store'), $this->validPayload())
            ->assertRedirect(route('login'));
    }

    public function test_the_admin_users_index_shows_a_badge_for_a_local_inspector(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->localInspector()->create(['display_name' => 'Badge Inspector']);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee(__('admin.users_page.local_inspector'));
    }

    public function test_an_admin_can_delete_a_local_inspector_with_no_history(): void
    {
        $admin = User::factory()->admin()->create();
        $inspector = User::factory()->localInspector()->create([
            'username' => 'loc.inspector.delete',
            'display_name' => 'Delete Me',
            'email' => 'loc.delete@example.com',
        ]);
        $hash = $inspector->password;

        $this->actingAs($admin)
            ->delete(route('admin.users.local-inspectors.destroy', $inspector))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('users', ['username' => 'loc.inspector.delete']);
        $this->assertDatabaseMissing('users', ['id' => $inspector->getKey()]);

        $audit = AuditLog::query()
            ->where('action', 'admin.users.local_inspector.deleted')
            ->where('auditable_id', $inspector->getKey())
            ->sole();

        $this->assertSame($admin->getKey(), $audit->actor_user_id);
        $this->assertSame($inspector->getKey(), $audit->new_values['id'] ?? null);
        $this->assertSame('loc.inspector.delete', $audit->new_values['username'] ?? null);
        $this->assertSame('Delete Me', $audit->new_values['display_name'] ?? null);
        $this->assertSame('loc.delete@example.com', $audit->new_values['email'] ?? null);
        $this->assertSame('hse_inspector', $audit->new_values['role'] ?? null);
        $this->assertArrayNotHasKey('password', $audit->new_values ?? []);
        $this->assertStringNotContainsString('password', (string) json_encode($audit->new_values));
        $this->assertStringNotContainsString((string) $hash, (string) json_encode($audit->new_values));
        $this->assertStringNotContainsString('password', (string) json_encode($audit->old_values));
        $this->assertStringNotContainsString((string) $hash, (string) json_encode($audit->old_values));

        // The deleted account can no longer sign in.
        $this->post(route('logout'));

        $this->from(route('login'))
            ->post(route('login.store'), [
                'username' => 'loc.inspector.delete',
                'password' => 'password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_a_local_inspector_with_history_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $inspector = User::factory()->localInspector()->create();
        Cod::factory()->create(['initiator_id' => $inspector->getKey()]);

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->delete(route('admin.users.local-inspectors.destroy', $inspector))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $inspector->getKey()]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'admin.users.local_inspector.deleted',
            'auditable_id' => $inspector->getKey(),
        ]);
    }

    public function test_delete_is_forbidden_for_a_directory_inspector(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->inspector()->create();

        $this->assertNotEmpty($target->ad_guid);
        $this->assertFalse($target->isLocalInspector());

        $this->actingAs($admin)
            ->delete(route('admin.users.local-inspectors.destroy', $target))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
    }

    public function test_delete_is_forbidden_for_a_local_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->localAdmin()->create();

        $this->assertFalse($target->isLocalInspector());

        $this->actingAs($admin)
            ->delete(route('admin.users.local-inspectors.destroy', $target))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
    }

    public function test_delete_is_forbidden_for_a_directory_user(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        $this->assertNotEmpty($target->ad_guid);
        $this->assertFalse($target->isLocalInspector());

        $this->actingAs($admin)
            ->delete(route('admin.users.local-inspectors.destroy', $target))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
    }

    public function test_an_inspector_cannot_delete_a_local_inspector(): void
    {
        $actor = User::factory()->inspector()->create();
        $target = User::factory()->localInspector()->create();

        $this->actingAs($actor)
            ->delete(route('admin.users.local-inspectors.destroy', $target))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
    }

    public function test_a_guest_is_redirected_from_local_inspector_deletion(): void
    {
        $target = User::factory()->localInspector()->create();

        $this->delete(route('admin.users.local-inspectors.destroy', $target))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
    }
}
