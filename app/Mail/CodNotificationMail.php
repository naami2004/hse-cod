<?php

namespace App\Mail;

use App\Jobs\SendCodNotificationJob;
use App\Models\Cod;
use App\Models\LaureatePeriod;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CodNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Cod $cod,
        public User $recipient,
        public string $type,
        public ?string $fromCode = null,
        public ?string $toCode = null,
        public ?LaureatePeriod $period = null,
        public ?int $rank = null,
    ) {}

    public function envelope(): Envelope
    {
        $replacements = [
            'company' => Branding::company(),
            'app' => Branding::appName(),
        ];

        $subject = match ($this->type) {
            SendCodNotificationJob::TYPE_CREATOR_STATUS => __('cod.notifications.status_subject', [
                'number' => $this->cod->number,
                'from' => $this->statusLabel($this->fromCode),
                'to' => $this->statusLabel($this->toCode),
            ] + $replacements),
            SendCodNotificationJob::TYPE_INSPECTORS_CREATED => __('cod.notifications.created_inspectors_subject', [
                'number' => $this->cod->number,
            ] + $replacements),
            SendCodNotificationJob::TYPE_ADMINS_CLOSED => __('cod.notifications.closed_admins_subject', [
                'number' => $this->cod->number,
            ] + $replacements),
            SendCodNotificationJob::TYPE_LAUREATE_THANKS => __('cod.notifications.laureate_thanks_subject', [
                'number' => $this->cod->number,
                'period' => $this->periodLabel(),
            ] + $replacements),
            default => __('cod.notifications.created_creator_subject', [
                'number' => $this->cod->number,
            ] + $replacements),
        };

        return new Envelope(
            from: new Address(
                (string) config('mail.from.address'),
                (string) config('mail.from.name')
            ),
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.cod-notification',
            text: 'emails.cod-notification-text',
            with: [
                'cod' => $this->cod,
                'type' => $this->type,
                'fromLabel' => $this->statusLabel($this->fromCode),
                'toLabel' => $this->statusLabel($this->toCode),
                'winnerName' => $this->cod->observer_name,
                'period' => $this->period,
                'periodLabel' => $this->periodLabel(),
                'rank' => $this->rank,
                'rankLabel' => $this->rankLabel(),
                'url' => route('cods.show', $this->cod),
                'companyName' => Branding::company(),
                'appName' => Branding::appName(),
                'rtl' => app()->getLocale() === 'ar',
            ],
        );
    }

    private function periodLabel(): string
    {
        if ($this->period === null) {
            return '—';
        }

        $dates = $this->period->start_date?->format('d/m/Y').' – '.$this->period->end_date?->format('d/m/Y');
        $label = trim((string) $this->period->label);

        return $label !== '' ? $label.' ('.$dates.')' : $dates;
    }

    private function rankLabel(): string
    {
        if ($this->rank === null) {
            return '—';
        }

        $key = 'laureates.public.place_'.$this->rank;
        $label = __($key);

        return $label === $key ? (string) $this->rank : $label;
    }

    private function statusLabel(?string $code): string
    {
        if ($code === null || $code === '') {
            return '—';
        }

        $label = __('cod.status.'.$code);

        return $label === 'cod.status.'.$code ? $code : $label;
    }
}
