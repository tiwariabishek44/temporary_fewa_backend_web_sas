<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class TestIntegrationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function build(): self
    {
        $appName = config('app.name');

        return $this->subject(__('settings.integrations.mail.subject', ['app' => $appName]))
            ->view('mail.settings.test-integration', [
                'appName' => $appName,
                'timestamp' => now(),
            ]);
    }
}
