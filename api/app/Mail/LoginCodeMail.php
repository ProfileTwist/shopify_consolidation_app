<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One-time sign-in code for passwordless login (HTML + plain-text parts). */
class LoginCodeMail extends Mailable
{
    use Queueable;

    public function __construct(
        public string $code,
        public int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->code} is your ".config('app.name').' sign-in code');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.login-code',
            text: 'mail.login-code-text',
            with: [
                'appName' => config('app.name'),
                'appUrl' => rtrim((string) config('app.url'), '/'),
            ],
        );
    }
}
