<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Throwable;

class MailCredentialsCheckCommand extends Command
{
    protected $signature = 'mail:verify';

    protected $description = 'Verify configured SMTP credentials by attempting a transport handshake.';

    public function handle(): int
    {
        $mailer = Mail::mailer('smtp');
        $transport = $mailer->getSymfonyTransport();

        if (! $transport instanceof TransportInterface) {
            $this->error('Unable to resolve the SMTP transport.');

            return self::FAILURE;
        }

        if (! method_exists($transport, 'start')) {
            $this->warn('SMTP transport does not expose a handshake method; consider sending a manual test email.');

            return self::SUCCESS;
        }

        try {
            $transport->start();

            if (method_exists($transport, 'stop')) {
                $transport->stop();
            }
        } catch (Throwable $exception) {
            $this->error('SMTP verification failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('SMTP credentials verified successfully.');

        return self::SUCCESS;
    }
}
