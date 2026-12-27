<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetMail extends Mailable
{
    public function __construct(public readonly string $url, string $locale)
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address((string) config('mail.from.address'), 'Duebook'), subject: __('mail.password.subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.message', text: 'mail.message-text', with: [
            'paragraphs' => [__('mail.password.body')],
            'action' => __('mail.password.action'),
            'note' => __('mail.password.note', ['minutes' => config('auth.passwords.users.expire')]),
            'from' => 'Duebook',
        ]);
    }
}
