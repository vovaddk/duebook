<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Support\Money\MoneyFormatter;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ReminderMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly Invoice $invoice,
        public readonly int $balance,
        public readonly bool $overdue,
        public readonly string $url,
        string $locale,
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        $seller = $this->invoice->seller ?? [];

        // The address is the application's, since only it is allowed to send. The name and the
        // answers belong to the company the customer knows.
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $seller['name'] ?? null),
            replyTo: isset($seller['email']) ? [new Address($seller['email'], $seller['name'] ?? null)] : [],
            subject: __($this->overdue ? 'mail.reminder.subject_after' : 'mail.reminder.subject_before', $this->values()),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.message', text: 'mail.message-text', with: [
            'paragraphs' => [
                __($this->overdue ? 'mail.reminder.after' : 'mail.reminder.before', $this->values()),
                __('mail.reminder.reference'),
            ],
            'action' => __('mail.reminder.action'),
            'note' => __('mail.reminder.note'),
            'from' => $this->invoice->seller['name'] ?? '',
        ]);
    }

    /** @return array<string, string> */
    private function values(): array
    {
        return [
            'number' => (string) $this->invoice->number,
            'date' => $this->invoice->due_date?->format('d.m.Y') ?? '',
            'amount' => MoneyFormatter::money($this->balance, $this->invoice->currency, $this->locale ?? 'en'),
        ];
    }
}
