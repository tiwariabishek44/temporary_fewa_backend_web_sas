<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

class SmtpCheckCommandTest extends TestCase
{
    public function test_mail_verify_command_succeeds_when_transport_starts(): void
    {
        $transport = new class implements TransportInterface
        {
            public bool $started = false;

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                return null;
            }

            public function __toString(): string
            {
                return 'smtp://stub';
            }

            public function start(): void
            {
                $this->started = true;
            }

            public function stop(): void
            {
                $this->started = false;
            }
        };

        Mail::mailer('smtp')->setSymfonyTransport($transport);

        $this->artisan('mail:verify')
            ->expectsOutput('SMTP credentials verified successfully.')
            ->assertExitCode(0);
    }

    public function test_mail_verify_command_reports_failure_on_exception(): void
    {
        $transport = new class implements TransportInterface
        {
            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                return null;
            }

            public function __toString(): string
            {
                return 'smtp://stub';
            }

            public function start(): void
            {
                throw new \RuntimeException('Unable to connect');
            }

            public function stop(): void
            {
                //
            }
        };

        Mail::mailer('smtp')->setSymfonyTransport($transport);

        $this->artisan('mail:verify')
            ->expectsOutput('SMTP verification failed: Unable to connect')
            ->assertExitCode(1);
    }
}
