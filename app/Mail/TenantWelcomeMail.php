<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TenantWelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $tenantName,
        public string $loginUrl,
        public string $username,
        public ?string $plaintextPassword,
        public string $recipientEmail,
        public string $recipientName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            to: [new Address($this->recipientEmail, $this->recipientName)],
            subject: "Your {$this->tenantName} admin account is ready",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.tenant-welcome');
    }
}
