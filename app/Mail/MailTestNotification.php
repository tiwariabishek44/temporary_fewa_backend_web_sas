<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Simple plain-text "is SMTP working?" probe used by the admin Mail Settings
 * page. Picks up whatever the runtime mail config currently is — including
 * overrides applied by MailConfigOverrideProvider — so a successful send
 * confirms the admin-supplied credentials reach the relay.
 */
class MailTestNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function build(): self
    {
        $appName = (string) config('app.name');

        return $this->subject(__('mail_settings.test.subject', ['app' => $appName]))
            ->text('mail.settings.mail-test-notification', [
                'appName' => $appName,
                'timestamp' => now()->toDateTimeString(),
            ]);
    }
}
