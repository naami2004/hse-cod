<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use App\Services\Auth\DirectoryAuthenticator;
use App\Services\Auth\DirectoryIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeDirectoryAuthenticator;
use Tests\TestCase;

/**
 * Directory login through LoginService (architecture §8): a fake directory
 * proves the role mapping, the display-field synchronisation and every refusal
 * rule without touching a real AD server.
 */
class LdapLoginTest extends TestCase
{
    use RefreshDatabase;

    private const DN_ADMINS = 'CN=HSE_App_Admins,OU=Installations,OU=Dep IT,OU=GTFT-SIEGE,DC=gtft,DC=dz';

    private const DN_INSPECTORS = 'CN=HSE_App_Inspectors,OU=Installations,OU=Dep IT,OU=GTFT-SIEGE,DC=gtft,DC=dz';

    public function test_a_directory_login_creates_the_user_with_the_mapped_role_and_display_fields(): void
    {
        $identity = new DirectoryIdentity(
            guid: '11111111-1111-1111-1111-111111111111',
            username: 'j.doe',
            displayName: 'Jane Doe',
            email: 'jane.doe@gtft.dz',
            department: 'HSE',
            service: 'HSE Division',
            groups: [self::DN_ADMINS],
        );

        $this->fakeDirectory($identity);

        $this->post(route('login.store'), [
            'username' => 'J.Doe',
            'password' => 'secret',
        ])->assertRedirect(route('home'));

        $user = User::query()->where('ad_guid', $identity->guid)->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('j.doe', $user->username);
        $this->assertSame('Jane Doe', $user->display_name);
        $this->assertSame('jane.doe@gtft.dz', $user->email);
        $this->assertSame('HSE Division', $user->service);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertSame(Department::query()->where('code', 'HSE')->value('id'), $user->department_id);
        $this->assertNotNull($user->last_login_at);
    }

    public function test_a_directory_login_syncs_an_existing_mapped_user(): void
    {
        $identity = new DirectoryIdentity(
            guid: '22222222-2222-2222-2222-222222222222',
            username: 's.benali',
            displayName: 'Samir Benali',
            email: 'samir.benali@gtft.dz',
            groups: [self::DN_INSPECTORS],
        );

        $user = User::factory()->forDirectory($identity->guid, 's.benali')->create([
            'display_name' => 'Old Name',
            'role' => UserRole::User,
        ]);

        $this->fakeDirectory($identity);

        $this->post(route('login.store'), [
            'username' => 's.benali',
            'password' => 'secret',
        ])->assertRedirect(route('home'));

        $user->refresh();

        $this->assertSame('Samir Benali', $user->display_name);
        $this->assertSame(UserRole::HseInspector, $user->role);
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_identity_without_a_mapped_group_is_refused(): void
    {
        $identity = new DirectoryIdentity(
            guid: '33333333-3333-3333-3333-333333333333',
            username: 'nobody',
            displayName: 'No Body',
            groups: ['CN=Domain Users,DC=gtft,DC=dz'],
        );

        $this->fakeDirectory($identity);

        $this->from(route('login'))
            ->post(route('login.store'), ['username' => 'nobody', 'password' => 'secret'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['ad_guid' => $identity->guid]);
    }

    public function test_a_blocked_directory_account_is_refused(): void
    {
        $identity = new DirectoryIdentity(
            guid: '44444444-4444-4444-4444-444444444444',
            username: 'blocked',
            displayName: 'Blocked User',
            groups: [self::DN_ADMINS],
        );

        User::factory()->forDirectory($identity->guid, 'blocked')->create(['is_active' => false]);

        $this->fakeDirectory($identity);

        $this->post(route('login.store'), ['username' => 'blocked', 'password' => 'secret'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertFalse(User::query()->where('ad_guid', $identity->guid)->firstOrFail()->is_active);
    }

    public function test_a_directory_identity_cannot_take_over_a_local_administrator(): void
    {
        $identity = new DirectoryIdentity(
            guid: '55555555-5555-5555-5555-555555555555',
            username: 'j.doe',
            displayName: 'Directory Admin',
            groups: [self::DN_ADMINS],
        );

        $localAdmin = User::factory()->localAdmin()->create([
            'ad_guid' => $identity->guid,
            'username' => 'admin.local',
        ]);

        $this->fakeDirectory($identity);

        $this->post(route('login.store'), ['username' => 'j.doe', 'password' => 'secret'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertTrue($localAdmin->fresh()->is_local_admin);
        $this->assertSame('admin.local', $localAdmin->fresh()->username);
    }

    public function test_a_renamed_directory_account_colliding_with_a_username_is_refused(): void
    {
        $identity = new DirectoryIdentity(
            guid: '66666666-6666-6666-6666-666666666666',
            username: 'j.doe',
            displayName: 'Renamed User',
            groups: [self::DN_ADMINS],
        );

        $existing = User::factory()->create([
            'ad_guid' => '99999999-9999-9999-9999-999999999999',
            'username' => 'j.doe',
        ]);

        $this->fakeDirectory($identity);

        $this->post(route('login.store'), ['username' => 'j.doe', 'password' => 'secret'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertSame(
            '99999999-9999-9999-9999-999999999999',
            $existing->fresh()->ad_guid
        );
    }

    public function test_the_local_administrator_can_still_log_in(): void
    {
        $localAdmin = User::factory()->localAdmin()->create(['username' => 'admin.local']);

        $fake = $this->fakeDirectory(null);

        $this->post(route('login.store'), [
            'username' => 'admin.local',
            'password' => 'password',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($localAdmin);
        $this->assertSame(0, $fake->calls, 'The directory must not be reached for a local administrator.');
    }

    private function fakeDirectory(?DirectoryIdentity $identity): FakeDirectoryAuthenticator
    {
        $fake = new FakeDirectoryAuthenticator($identity);

        $this->app->instance(DirectoryAuthenticator::class, $fake);

        return $fake;
    }
}
