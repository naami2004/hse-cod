<?php

namespace Tests\Feature\Cod;

use App\Jobs\SendCodNotificationJob;
use App\Mail\CodNotificationMail;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\CodStatusHistory;
use App\Models\Department;
use App\Models\Laureate;
use App\Models\LaureatePeriod;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CodWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class CodNotificationTest extends TestCase
{
    use CodTestHelpers, RefreshDatabase;

    public function test_creation_queues_creator_and_inspector_notifications(): void
    {
        Queue::fake();

        $creator = User::factory()->create(['email' => 'creator@example.local']);
        $inspector = User::factory()->inspector()->create(['email' => 'inspector@example.local']);

        $this->actingAs($creator)
            ->post(route('cods.store'), $this->validPayload())
            ->assertSessionHasNoErrors();

        Queue::assertPushed(SendCodNotificationJob::class, fn (SendCodNotificationJob $job): bool => $job->type === SendCodNotificationJob::TYPE_CREATOR_CREATED
            && $job->userId === $creator->getKey());
        Queue::assertPushed(SendCodNotificationJob::class, fn (SendCodNotificationJob $job): bool => $job->type === SendCodNotificationJob::TYPE_INSPECTORS_CREATED
            && $job->userId === $inspector->getKey());
    }

    public function test_anonymous_creation_skips_the_creator_notification(): void
    {
        Queue::fake();

        $inspector = User::factory()->inspector()->create(['email' => 'inspector@example.local']);

        $this->post(route('cods.store'), $this->anonymousPayload())
            ->assertSessionHasNoErrors();

        Queue::assertNotPushed(SendCodNotificationJob::class, fn (SendCodNotificationJob $job): bool => $job->type === SendCodNotificationJob::TYPE_CREATOR_CREATED);
        Queue::assertPushed(SendCodNotificationJob::class, fn (SendCodNotificationJob $job): bool => $job->type === SendCodNotificationJob::TYPE_INSPECTORS_CREATED
            && $job->userId === $inspector->getKey());
    }

    public function test_a_disabled_toggle_dispatches_nothing_for_that_type(): void
    {
        Queue::fake();
        $this->setToggle(AppSetting::KEY_NOTIFY_INSPECTORS, false);

        $creator = User::factory()->create(['email' => 'creator@example.local']);
        User::factory()->inspector()->create(['email' => 'inspector@example.local']);

        $this->actingAs($creator)
            ->post(route('cods.store'), $this->validPayload())
            ->assertSessionHasNoErrors();

        Queue::assertNotPushed(SendCodNotificationJob::class, fn (SendCodNotificationJob $job): bool => $job->type === SendCodNotificationJob::TYPE_INSPECTORS_CREATED);
        Queue::assertPushed(SendCodNotificationJob::class, fn (SendCodNotificationJob $job): bool => $job->type === SendCodNotificationJob::TYPE_CREATOR_CREATED);
    }

    public function test_the_job_sends_a_localized_mail_when_the_toggle_is_on(): void
    {
        Mail::fake();

        $creator = User::factory()->create(['email' => 'creator@example.local', 'locale' => 'en']);
        $cod = Cod::factory()->create(['initiator_id' => $creator->getKey()]);

        (new SendCodNotificationJob(SendCodNotificationJob::TYPE_CREATOR_CREATED, $cod->getKey(), $creator->getKey()))
            ->handle(app(AuditLogger::class));

        Mail::assertSent(CodNotificationMail::class, fn (CodNotificationMail $mail): bool => $mail->hasTo('creator@example.local')
            && str_contains($mail->render(), $cod->number));

        // Every send is also recorded in the audit trail.
        $this->assertTrue(AuditLog::query()
            ->where('action', 'cod.notification.sent')
            ->where('auditable_id', $cod->getKey())
            ->exists());
    }

    public function test_the_job_respects_the_toggle_at_send_time(): void
    {
        Mail::fake();
        $this->setToggle(AppSetting::KEY_NOTIFY_CREATOR, false);

        $creator = User::factory()->create(['email' => 'creator@example.local']);
        $cod = Cod::factory()->create(['initiator_id' => $creator->getKey()]);

        (new SendCodNotificationJob(SendCodNotificationJob::TYPE_CREATOR_CREATED, $cod->getKey(), $creator->getKey()))
            ->handle(app(AuditLogger::class));

        Mail::assertNothingSent();
    }

    public function test_no_status_mail_when_the_creator_changes_their_own_status(): void
    {
        Mail::fake();

        $creator = User::factory()->inspector()->create(['email' => 'creator@example.local']);
        $cod = Cod::factory()->create(['initiator_id' => $creator->getKey()]);
        $history = CodStatusHistory::create([
            'cod_id' => $cod->getKey(),
            'from_status_id' => CodStatus::query()->where('code', CodStatus::CODE_LANCE)->value('id'),
            'to_status_id' => CodStatus::query()->where('code', CodStatus::CODE_EN_COURS)->value('id'),
            'actor_user_id' => $creator->getKey(),
        ]);

        (new SendCodNotificationJob(
            SendCodNotificationJob::TYPE_CREATOR_STATUS,
            $cod->getKey(),
            $creator->getKey(),
            $history->getKey(),
            $creator->getKey(),
        ))->handle(app(AuditLogger::class));

        Mail::assertNothingSent();
    }

    public function test_closure_queues_admin_notifications(): void
    {
        Queue::fake();

        $creator = User::factory()->create(['email' => 'creator@example.local']);
        $inspector = User::factory()->inspector()->create(['email' => 'inspector@example.local']);
        $adminActor = User::factory()->admin()->create(['email' => 'actor@example.local']);
        $otherAdmin = User::factory()->admin()->create(['email' => 'admin@example.local']);
        $cod = Cod::factory()->status(CodStatus::CODE_AFFECTEE)->create([
            'initiator_id' => $creator->getKey(),
            'responsible_department_id' => Department::query()->where('code', 'HSE')->value('id'),
        ]);

        app(CodWorkflow::class)->close($cod, $adminActor, [
            'closure_name' => 'Chef HSE',
            'preventive_curative_actions' => 'Actions réalisées et vérifiées.',
        ]);

        Queue::assertPushed(SendCodNotificationJob::class, fn (SendCodNotificationJob $job): bool => $job->type === SendCodNotificationJob::TYPE_ADMINS_CLOSED
            && $job->userId === $otherAdmin->getKey());
        Queue::assertNotPushed(SendCodNotificationJob::class, fn (SendCodNotificationJob $job): bool => $job->type === SendCodNotificationJob::TYPE_ADMINS_CLOSED
            && $job->userId === $adminActor->getKey());
        // The creator also gets the status-change notice (Affectée -> Clôturée).
        Queue::assertPushed(SendCodNotificationJob::class, fn (SendCodNotificationJob $job): bool => $job->type === SendCodNotificationJob::TYPE_CREATOR_STATUS
            && $job->userId === $creator->getKey());
    }

    public function test_an_smtp_failure_never_breaks_cod_creation(): void
    {
        Mail::shouldReceive('to')->zeroOrMoreTimes()->andThrow(new RuntimeException('SMTP unavailable'));

        $creator = User::factory()->create(['email' => 'creator@example.local']);
        User::factory()->inspector()->create(['email' => 'inspector@example.local']);

        $this->actingAs($creator)
            ->post(route('cods.store'), $this->validPayload())
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Cod::query()->count());
    }

    public function test_admin_can_toggle_notifications_from_the_settings_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'cod_number_pattern' => 'COD-{YYYY}-{SEQ:4}',
                'default_theme' => 'modern',
                'department_link_ttl_days' => 28,
                AppSetting::KEY_NOTIFY_CREATOR => '1',
                AppSetting::KEY_NOTIFY_LAUREATE_THANKS => '1',
                // inspectors/admins toggles absent = off
            ])
            ->assertRedirect();

        $this->assertTrue((bool) AppSetting::getValue(AppSetting::KEY_NOTIFY_CREATOR, false));
        $this->assertTrue((bool) AppSetting::getValue(AppSetting::KEY_NOTIFY_LAUREATE_THANKS, false));
        $this->assertFalse((bool) AppSetting::getValue(AppSetting::KEY_NOTIFY_INSPECTORS, true));
        $this->assertFalse((bool) AppSetting::getValue(AppSetting::KEY_NOTIFY_ADMINS, true));
    }

    public function test_closing_a_period_sends_a_thank_you_mail_to_each_winners_initiator(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create(['email' => 'admin@example.local']);
        $period = $this->laureatePeriod($admin);
        $winners = [];

        foreach ([['Alice Lauréate', 'alice@example.local'], ['Bob Lauréat', 'bob@example.local'], ['Carol Lauréate', 'carol@example.local']] as $index => [$name, $email]) {
            $initiator = User::factory()->create(['email' => $email]);
            $cod = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create([
                'initiator_id' => $initiator->getKey(),
                'observer_name' => $name,
                'observed_date' => '2026-03-10',
                'closed_at' => '2026-03-15 09:00:00',
            ]);
            $winners[] = ['cod' => $cod, 'email' => $email, 'rank' => $index + 1, 'name' => $name];
            Laureate::query()->create([
                'laureate_period_id' => $period->getKey(),
                'cod_id' => $cod->getKey(),
                'rank' => $index + 1,
                'selected_by_user_id' => $admin->getKey(),
                'selected_at' => now(),
            ]);
        }

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.close', $period))
            ->assertOk()
            ->assertJsonPath('data.is_closed', true);

        $this->assertTrue($period->fresh()->is_closed);
        Mail::assertSentCount(3);

        foreach ($winners as $winner) {
            Mail::assertSent(CodNotificationMail::class, fn (CodNotificationMail $mail): bool => $mail->hasTo($winner['email'])
                && $mail->type === SendCodNotificationJob::TYPE_LAUREATE_THANKS
                && $mail->cod->getKey() === $winner['cod']->getKey()
                && $mail->period?->getKey() === $period->getKey()
                && $mail->rank === $winner['rank']
                && str_contains($mail->render(), $winner['name']));
        }

        // The job records the period on its sent audit row (dedup source).
        $sentRows = AuditLog::query()
            ->where('action', 'cod.notification.sent')
            ->whereIn('auditable_id', collect($winners)->pluck('cod')->map(fn (Cod $cod) => $cod->getKey())->all())
            ->get()
            ->filter(fn (AuditLog $row): bool => ($row->new_values['type'] ?? null) === SendCodNotificationJob::TYPE_LAUREATE_THANKS
                && (int) ($row->new_values['laureate_period_id'] ?? 0) === (int) $period->getKey());

        $this->assertCount(3, $sentRows);
    }

    public function test_a_disabled_laureate_thanks_toggle_sends_nothing_on_close(): void
    {
        Mail::fake();
        $this->setToggle(AppSetting::KEY_NOTIFY_LAUREATE_THANKS, false);

        $admin = User::factory()->admin()->create();
        $period = $this->laureatePeriod($admin);
        $this->laureateWinner($admin, $period, 1);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.close', $period))
            ->assertOk();

        Mail::assertNothingSent();
        $this->assertTrue($period->fresh()->is_closed);
    }

    public function test_winners_without_a_reachable_initiator_are_skipped_on_close(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create();
        $period = $this->laureatePeriod($admin);

        // Legacy anonymous winner: no initiator at all.
        $anonymous = Cod::factory()->anonymous()->status(CodStatus::CODE_CLOTUREE)->create([
            'observed_date' => '2026-03-10',
            'closed_at' => '2026-03-15 09:00:00',
        ]);
        Laureate::query()->create([
            'laureate_period_id' => $period->getKey(),
            'cod_id' => $anonymous->getKey(),
            'rank' => 1,
            'selected_by_user_id' => $admin->getKey(),
            'selected_at' => now(),
        ]);

        // Inactive initiator, and initiator without an e-mail address.
        $this->laureateWinner($admin, $period, 2, User::factory()->create(['email' => 'inactive@example.local', 'is_active' => false]));
        $this->laureateWinner($admin, $period, 3, User::factory()->create(['email' => null]));

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.close', $period))
            ->assertOk();

        Mail::assertNothingSent();
        $this->assertTrue($period->fresh()->is_closed);
    }

    public function test_a_mail_failure_never_blocks_the_period_close(): void
    {
        Mail::shouldReceive('to')->zeroOrMoreTimes()->andThrow(new RuntimeException('SMTP unavailable'));

        $admin = User::factory()->admin()->create();
        $period = $this->laureatePeriod($admin);
        $this->laureateWinner($admin, $period, 1);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.close', $period))
            ->assertOk()
            ->assertJsonPath('data.is_closed', true);

        $this->assertTrue($period->fresh()->is_closed);
    }

    public function test_reclosing_a_period_does_not_thank_the_same_winner_twice(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create();
        $period = $this->laureatePeriod($admin);
        $this->laureateWinner($admin, $period, 1);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.close', $period))
            ->assertOk();
        Mail::assertSentCount(1);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.reopen', $period))
            ->assertOk();
        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.close', $period))
            ->assertOk();

        Mail::assertSentCount(1);
    }

    private function laureatePeriod(User $admin): LaureatePeriod
    {
        return LaureatePeriod::query()->create([
            'year' => 2026,
            'label' => 'Premier semestre 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
            'is_closed' => false,
            'created_by_user_id' => $admin->getKey(),
        ]);
    }

    private function laureateWinner(User $admin, LaureatePeriod $period, int $rank, ?User $initiator = null): Cod
    {
        $initiator ??= User::factory()->create(['email' => 'winner'.$rank.'@example.local']);

        $cod = Cod::factory()->status(CodStatus::CODE_EN_COURS)->create([
            'initiator_id' => $initiator->getKey(),
            'observer_name' => 'Gagnant '.$rank,
            'observed_date' => '2026-03-10',
        ]);

        Laureate::query()->create([
            'laureate_period_id' => $period->getKey(),
            'cod_id' => $cod->getKey(),
            'rank' => $rank,
            'selected_by_user_id' => $admin->getKey(),
            'selected_at' => now(),
        ]);

        return $cod;
    }

    private function setToggle(string $key, bool $enabled): void
    {
        AppSetting::updateOrCreate(
            ['key' => $key],
            ['value' => $enabled ? '1' : '0', 'type' => 'bool']
        );
    }
}
