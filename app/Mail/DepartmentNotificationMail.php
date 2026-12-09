<?php

namespace App\Mail;

use App\Models\Cod;
use App\Models\Department;
use App\Support\Branding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Department notification for one COD. Carries the department-link URL
 * resolved at send time by SendDepartmentNotificationJob (never queued
 * as part of a job payload).
 */
class DepartmentNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Cod $cod,
        public Department $department,
        public ?string $linkUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address'),
                (string) config('mail.from.name')
            ),
            subject: __('cod.notifications.department_assigned_subject', [
                'number' => $this->cod->number,
                'department' => $this->department->displayName(),
                'company' => Branding::company(),
                'app' => Branding::appName(),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.department-notification',
            text: 'emails.department-notification-text',
            with: [
                'cod' => $this->cod,
                'department' => $this->department,
                'linkUrl' => $this->linkUrl,
                'companyName' => Branding::company(),
                'appName' => Branding::appName(),
                'rtl' => app()->getLocale() === 'ar',
            ],
        );
    }
}
