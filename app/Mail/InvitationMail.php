<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Encrypted in the queue, because the address in it is a secret. */
class InvitationMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable;

    public function __construct(
        public readonly string $companyName,
        public readonly string $inviterName,
        public readonly string $url,
        string $locale,
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address((string) config('mail.from.address'), 'Duebook'), subject: __('mail.invitation.subject', ['company' => $this->companyName]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.message', text: 'mail.message-text', with: [
            'paragraphs' => [__('mail.invitation.body', ['name' => $this->inviterName, 'company' => $this->companyName])],
            'action' => __('mail.invitation.action'),
            'note' => __('mail.invitation.note'),
            'from' => 'Duebook',
        ]);
    }
}
