<?php

namespace Tests\Feature\Cod;

use App\Jobs\SendDepartmentNotificationJob;
use App\Mail\DepartmentNotificationMail;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DepartmentLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Manual department notification e-mail: queued per configured address on
 * the responsible department, link resolved at send time, no auto-send.
 */
class DepartmentNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function departmentWithEmails(?string $emails): Department
    {
        return Department::create([
            'code' => 'NOTIF',
            'name_fr' => 'Département notifié',
            'name_en' => 'Notified department',
            'name_ar' => 'القسم المُبلَّغ',
            'notification_emails' => $emails,
            'is_active' => true,
            'sort_order' => 50,
        ]);
    }

    private function assignedCod(Department $department): Cod
    {
        return Cod::factory()->create([
            'responsible_department_id' => $department->getKey(),
        ]);
    }

    public function test_sending_queues_one_job_per_configured_address(): void
    {
        Queue::fake();

        $inspector = User::factory()->inspector()->create();
        $department = $this->departmentWithEmails('a@example.local, B@example.local');
        $cod = $this->assignedCod($department);

        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->post(route('cods.department-link.send', $cod))
            ->assertRedirect(route('cods.show', $cod))
            ->assertSessionHas('success', __('cod.department_link.send_queued', ['count' => 2]))
            ->assertSessionHasNoErrors();

        Queue::assertPushed(SendDepartmentNotificationJob::class, fn (SendDepartmentNotificationJob $job): bool => $job->codId === $cod->getKey()
            && $job->departmentId === $department->getKey()
            && $job->recipientEmail === 'a@example.local'
            && $job->actorId === $inspector->getKey());
        Queue::assertPushed(SendDepartmentNotificationJob::class, fn (SendDepartmentNotificationJob $job): bool => $job->codId === $cod->getKey()
            && $job->departmentId === $department->getKey()
            && $job->recipientEmail === 'B@example.local'
            && $job->actorId === $inspector->getKey());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'cod.department_link.email_requested',
            'auditable_id' => $cod->getKey(),
            'actor_user_id' => $inspector->getKey(),
        ]);
        $row = AuditLog::query()->where('action', 'cod.department_link.email_requested')->sole();
        $this->assertSame(2, $row->new_values['recipients_count'] ?? null);
        $this->assertSame($department->getKey(), $row->new_values['department_id'] ?? null);
    }

    public function test_sending_without_configured_addresses_warns_and_queues_nothing(): void
    {
        Queue::fake();

        $inspector = User::factory()->inspector()->create();
        $department = $this->departmentWithEmails(null);
        $cod = $this->assignedCod($department);

        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->post(route('cods.department-link.send', $cod))
            ->assertRedirect(route('cods.show', $cod))
            ->assertSessionHas('warning', __('cod.department_link.no_recipients'))
            ->assertSessionHasNoErrors();

        Queue::assertNotPushed(SendDepartmentNotificationJob::class);
    }

    public function test_sending_without_a_responsible_department_warns(): void
    {
        Queue::fake();

        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['responsible_department_id' => null]);

        $this->actingAs($inspector)
            ->from(route('cods.show', $cod))
            ->post(route('cods.department-link.send', $cod))
            ->assertRedirect(route('cods.show', $cod))
            ->assertSessionHas('warning', __('cod.department_link.assign_first'));

        Queue::assertNotPushed(SendDepartmentNotificationJob::class);
    }

    public function test_a_plain_user_cannot_send_the_department_notification(): void
    {
        Queue::fake();

        $plain = User::factory()->create();
        $department = $this->departmentWithEmails('a@example.local');
        $cod = $this->assignedCod($department);
        $cod->forceFill(['initiator_id' => $plain->getKey()])->save();

        $this->actingAs($plain)
            ->post(route('cods.department-link.send', $cod))
            ->assertForbidden();

        Queue::assertNotPushed(SendDepartmentNotificationJob::class);
    }

    public function test_the_job_sends_the_mail_with_the_active_link_resolved_at_send_time(): void
    {
        Mail::fake();

        $inspector = User::factory()->inspector()->create();
        $department = $this->departmentWithEmails('dept@example.local');
        $cod = $this->assignedCod($department);

        ['token' => $token] = app(DepartmentLinkService::class)->issue($cod->fresh(), $inspector);

        $job = new SendDepartmentNotificationJob(
            $cod->getKey(),
            $department->getKey(),
            'dept@example.local',
            $inspector->getKey(),
            'fr',
        );

        // The plain token never enters the queued payload.
        $this->assertStringNotContainsString($token, serialize($job));

        $job->handle(app(AuditLogger::class), app(DepartmentLinkService::class));

        Mail::assertSent(DepartmentNotificationMail::class, fn (DepartmentNotificationMail $mail): bool => $mail->hasTo('dept@example.local')
            && $mail->cod->getKey() === $cod->getKey()
            && $mail->department->getKey() === $department->getKey()
            && $mail->linkUrl === route('department-link.show', $token));

        $row = AuditLog::query()
            ->where('action', 'cod.department_notification.sent')
            ->where('auditable_id', $cod->getKey())
            ->sole();

        $this->assertSame($department->getKey(), $row->new_values['department_id'] ?? null);
        $this->assertSame('dept@example.local', $row->new_values['recipient_email'] ?? null);
        $this->assertTrue($row->new_values['has_link'] ?? null);
        $this->assertSame($inspector->getKey(), $row->actor_user_id);
        $this->assertStringNotContainsString($token, (string) json_encode($row->new_values));
    }

    public function test_the_job_skips_a_recipient_removed_from_the_department_configuration(): void
    {
        Mail::fake();

        $inspector = User::factory()->inspector()->create();
        $department = $this->departmentWithEmails('dept@example.local');
        $cod = $this->assignedCod($department);

        $job = new SendDepartmentNotificationJob(
            $cod->getKey(),
            $department->getKey(),
            'dept@example.local',
            $inspector->getKey(),
            'fr',
        );

        // The address is removed between dispatch and send.
        $department->update(['notification_emails' => 'other@example.local']);

        $job->handle(app(AuditLogger::class), app(DepartmentLinkService::class));

        Mail::assertNothingSent();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'cod.department_notification.sent']);
    }

    public function test_a_mail_failure_is_audited_and_rethrown_for_queue_retry(): void
    {
        Mail::shouldReceive('to')->zeroOrMoreTimes()->andThrow(new RuntimeException('SMTP unavailable'));

        $inspector = User::factory()->inspector()->create();
        $department = $this->departmentWithEmails('dept@example.local');
        $cod = $this->assignedCod($department);

        $job = new SendDepartmentNotificationJob(
            $cod->getKey(),
            $department->getKey(),
            'dept@example.local',
            $inspector->getKey(),
            'fr',
        );

        $thrown = null;

        try {
            $job->handle(app(AuditLogger::class), app(DepartmentLinkService::class));
        } catch (RuntimeException $exception) {
            $thrown = $exception;
        }

        $this->assertNotNull($thrown);
        $this->assertSame('SMTP unavailable', $thrown->getMessage());

        $row = AuditLog::query()
            ->where('action', 'cod.department_notification.failed')
            ->where('auditable_id', $cod->getKey())
            ->sole();

        $this->assertSame('failed', $row->new_values['result'] ?? null);
        $this->assertSame('dept@example.local', $row->new_values['recipient_email'] ?? null);
        $this->assertStringContainsString('SMTP unavailable', (string) ($row->new_values['error'] ?? ''));
    }
}
