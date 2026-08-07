<?php

namespace App\Mail;

use App\Models\SignupRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SignupVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public SignupRequest $signupRequest,
        public string $verifyUrl,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->signupRequest->locale === 'ne'
            ? 'आफ्नो फेवाओएमएस कार्यक्षेत्र पुष्टि गर्नुहोस्'
            : 'Verify your FewaOMS workspace';

        return new Envelope(
            to: [new Address($this->signupRequest->admin_email, $this->signupRequest->admin_name)],
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.signup-verification');
    }
}
