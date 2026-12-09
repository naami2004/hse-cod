<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeleteAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_deletes_a_local_admin_with_no_dependent_rows(): void
    {
        User::factory()->admin()->create(['username' => 'keeper']);
        $target = User::factory()->localAdmin()->create([
            'username' => 'old.admin',
            'display_name' => 'Old Admin',
        ]);

        $this->artisan('hse:delete-admin', ['username' => 'old.admin', '--yes' => true])
            ->expectsOutputToContain("Admin 'old.admin' (id {$target->getKey()}) deleted.")
            ->assertExitCode(0);

        $this->assertDatabaseMissing('users', ['id' => $target->getKey()]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.deleted',
            'actor_user_id' => null,
            'auditable_type' => User::class,
            'auditable_id' => $target->getKey(),
        ]);

        $log = AuditLog::query()->where('action', 'admin.deleted')->firstOrFail();
        $this->assertSame('old.admin', $log->new_values['username'] ?? null);
        $this->assertSame('Old Admin', $log->new_values['display_name'] ?? null);
        $this->assertSame('admin', $log->new_values['role'] ?? null);
        $this->assertTrue($log->new_values['is_local_admin'] ?? false);
    }

    public function test_it_refuses_a_non_admin_account(): void
    {
        User::factory()->admin()->create(['username' => 'keeper']);
        $user = User::factory()->create([
            'username' => 'plain.user',
            'role' => UserRole::User,
        ]);

        $this->artisan('hse:delete-admin', ['username' => 'plain.user', '--yes' => true])
            ->expectsOutputToContain("User 'plain.user' is not an admin")
            ->assertExitCode(1);

        $this->assertDatabaseHas('users', ['id' => $user->getKey(), 'username' => 'plain.user']);
    }

    public function test_it_refuses_an_ad_managed_administrator(): void
    {
        User::factory()->admin()->create(['username' => 'keeper']);
        $adAdmin = User::factory()->admin()->create([
            'username' => 'ad.admin',
            'ad_guid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'is_local_admin' => false,
        ]);

        $this->artisan('hse:delete-admin', ['username' => 'ad.admin', '--yes' => true])
            ->expectsOutputToContain("User 'ad.admin' is an AD-managed administrator (is_local_admin = no), not a local administrator.")
            ->assertExitCode(1);

        $this->assertDatabaseHas('users', ['id' => $adAdmin->getKey(), 'username' => 'ad.admin']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'admin.deleted']);
    }

    public function test_it_refuses_the_configured_local_admin_without_force_local(): void
    {
        config(['cod.local_admin.username' => 'admin']);
        User::factory()->admin()->create(['username' => 'keeper']);
        $local = User::factory()->localAdmin()->create(['username' => 'admin']);

        $this->artisan('hse:delete-admin', ['username' => 'admin', '--yes' => true])
            ->expectsOutputToContain('configured local administrator')
            ->assertExitCode(1);

        $this->assertDatabaseHas('users', ['id' => $local->getKey(), 'username' => 'admin']);

        $this->artisan('hse:delete-admin', ['username' => 'admin', '--yes' => true, '--force-local' => true])
            ->expectsOutputToContain("Admin 'admin' (id {$local->getKey()}) deleted.")
            ->assertExitCode(0);

        $this->assertDatabaseMissing('users', ['id' => $local->getKey()]);
    }

    public function test_it_refuses_when_only_one_admin_would_remain(): void
    {
        $only = User::factory()->localAdmin()->create(['username' => 'solo.admin']);

        $this->artisan('hse:delete-admin', ['username' => 'solo.admin', '--yes' => true])
            ->expectsOutputToContain('no other admin would remain')
            ->assertExitCode(1);

        $this->assertDatabaseHas('users', ['id' => $only->getKey()]);
    }

    public function test_it_refuses_when_the_admin_initiated_a_cod(): void
    {
        User::factory()->admin()->create(['username' => 'keeper']);
        $target = User::factory()->localAdmin()->create(['username' => 'cod.owner']);
        $cod = Cod::factory()->create(['initiator_id' => $target->getKey()]);

        $this->artisan('hse:delete-admin', ['username' => 'cod.owner', '--yes' => true])
            ->expectsOutputToContain('cannot be deleted because history still references it')
            ->assertExitCode(1);

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
        $this->assertDatabaseHas('cods', ['id' => $cod->getKey(), 'initiator_id' => $target->getKey()]);
    }

    public function test_dry_run_writes_nothing(): void
    {
        User::factory()->admin()->create(['username' => 'keeper']);
        $target = User::factory()->localAdmin()->create(['username' => 'dry.run']);

        $this->artisan('hse:delete-admin', ['username' => 'dry.run', '--dry-run' => true])
            ->expectsOutputToContain('Dry run: nothing was deleted.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'admin.deleted']);
    }

    public function test_unknown_username_fails(): void
    {
        $this->artisan('hse:delete-admin', ['username' => 'nobody', '--yes' => true])
            ->expectsOutputToContain("No user found with username 'nobody'.")
            ->assertExitCode(1);
    }

    /**
     * Every column declared restrictOnDelete in the migrations must block the
     * deletion, not only `cods.initiator_id`.
     */
    public function test_it_refuses_when_any_restrict_on_delete_reference_exists(): void
    {
        User::factory()->admin()->create(['username' => 'keeper']);

        $statusId = CodStatus::query()->value('id');
        $departmentId = Department::query()->value('id');

        $cases = [
            'cods.initiator_id' => function (User $target): void {
                Cod::factory()->create(['initiator_id' => $target->getKey()]);
            },
            'cods.closed_by_user_id' => function (User $target): void {
                Cod::factory()->create(['closed_by_user_id' => $target->getKey()]);
            },
            'cod_comments.user_id' => function (User $target): void {
                $cod = Cod::factory()->create();
                DB::table('cod_comments')->insert([
                    'cod_id' => $cod->getKey(),
                    'user_id' => $target->getKey(),
                    'body' => 'Commentaire de test',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
            'cod_signatures.signed_by_user_id' => function (User $target): void {
                $cod = Cod::factory()->create();
                DB::table('cod_signatures')->insert([
                    'cod_id' => $cod->getKey(),
                    'signed_by_user_id' => $target->getKey(),
                    'signer_name' => $target->display_name,
                    'signed_at' => now(),
                    'integrity_hash' => str_repeat('a', 64),
                    'payload_snapshot' => json_encode(['qa' => true]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
            'cod_department_links.created_by_user_id' => function (User $target): void {
                $cod = Cod::factory()->create();
                DB::table('cod_department_links')->insert([
                    'cod_id' => $cod->getKey(),
                    'department_id' => Department::query()->value('id'),
                    'token_hash' => hash('sha256', 'qa-token'),
                    'expires_at' => now()->addDays(7),
                    'created_by_user_id' => $target->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
            'laureate_periods.created_by_user_id' => function (User $target): void {
                DB::table('laureate_periods')->insert([
                    'year' => 2026,
                    'label' => 'Période QA',
                    'start_date' => now()->startOfYear()->toDateString(),
                    'end_date' => now()->endOfYear()->toDateString(),
                    'is_closed' => false,
                    'created_by_user_id' => $target->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
            'laureates.selected_by_user_id' => function (User $target): void {
                $cod = Cod::factory()->create();
                $periodId = DB::table('laureate_periods')->insertGetId([
                    'year' => 2025,
                    'label' => 'Période QA',
                    'start_date' => '2025-01-01',
                    'end_date' => '2025-12-31',
                    'is_closed' => true,
                    'created_by_user_id' => User::query()->where('username', 'keeper')->value('id'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('laureates')->insert([
                    'laureate_period_id' => $periodId,
                    'cod_id' => $cod->getKey(),
                    'rank' => 1,
                    'selected_by_user_id' => $target->getKey(),
                    'selected_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
        ];

        // cod_status_history needs a status row; fold it into the list after
        // the shared ids are known.
        $cases['cod_status_history.actor_user_id'] = function (User $target) use ($statusId): void {
            $cod = Cod::factory()->create();
            DB::table('cod_status_history')->insert([
                'cod_id' => $cod->getKey(),
                'from_status_id' => null,
                'to_status_id' => $statusId,
                'actor_user_id' => $target->getKey(),
                'reason' => null,
                'created_at' => now(),
            ]);
        };

        $this->assertSame(8, count($cases));

        foreach ($cases as $reference => $makeReference) {
            $username = 'blocked.'.str_replace(['.', '_'], '-', $reference);
            $target = User::factory()->localAdmin()->create(['username' => $username]);

            $makeReference($target);

            $this->artisan('hse:delete-admin', ['username' => $username, '--yes' => true])
                ->expectsOutputToContain('cannot be deleted because history still references it')
                ->assertExitCode(1);

            $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
            $this->assertDatabaseMissing('audit_logs', [
                'action' => 'admin.deleted',
                'auditable_id' => $target->getKey(),
            ]);
        }
    }

    public function test_it_deletes_the_database_sessions_of_the_deleted_admin(): void
    {
        config(['session.driver' => 'database']);

        User::factory()->admin()->create(['username' => 'keeper']);
        $target = User::factory()->localAdmin()->create(['username' => 'session.admin']);
        $other = User::factory()->create(['username' => 'other.user']);

        DB::table('sessions')->insert([
            [
                'id' => 'target-session',
                'user_id' => $target->getKey(),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'phpunit',
                'payload' => 'x',
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'other-session',
                'user_id' => $other->getKey(),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'phpunit',
                'payload' => 'x',
                'last_activity' => now()->timestamp,
            ],
        ]);

        $this->artisan('hse:delete-admin', ['username' => 'session.admin', '--yes' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);
    }

    public function test_it_cancels_when_the_confirmation_is_declined(): void
    {
        User::factory()->admin()->create(['username' => 'keeper']);
        $target = User::factory()->localAdmin()->create(['username' => 'confirm.admin']);

        $this->artisan('hse:delete-admin', ['username' => 'confirm.admin'])
            ->expectsConfirmation(
                "Delete admin 'confirm.admin' (id {$target->getKey()})? This cannot be undone.",
                'no',
            )
            ->expectsOutputToContain('Cancelled.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $target->getKey()]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'admin.deleted']);
    }

    public function test_informational_references_do_not_block_the_deletion(): void
    {
        User::factory()->admin()->create(['username' => 'keeper']);
        $target = User::factory()->localAdmin()->create(['username' => 'info.admin']);

        // nullOnDelete references: they must be nulled, never block.
        DB::table('app_settings')
            ->where('key', 'company_logo_path')
            ->update(['updated_by_user_id' => $target->getKey()]);

        DB::table('audit_logs')->insert([
            'actor_user_id' => $target->getKey(),
            'actor_name' => $target->display_name,
            'action' => 'user.login',
            'auditable_type' => 'system',
            'auditable_id' => null,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => '127.0.0.1',
            'session_id' => null,
            'created_at' => now(),
        ]);

        $this->artisan('hse:delete-admin', ['username' => 'info.admin', '--yes' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('users', ['id' => $target->getKey()]);
        // The audit row survives, with its actor nulled by the FK.
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.login']);
        $this->assertNull(
            DB::table('audit_logs')->where('action', 'user.login')->value('actor_user_id')
        );
        $this->assertNull(
            DB::table('app_settings')->where('key', 'company_logo_path')->value('updated_by_user_id')
        );
    }
}
