<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One layout for every Convie email. */
class ConvieMail extends Mailable
{
    public function __construct(
        public string $title,
        public array $lines,
        public ?array $action = null,
        public ?string $code = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.message', text: 'mail.message-text');
    }
}
