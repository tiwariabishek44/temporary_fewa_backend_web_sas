<?php

namespace App\Mail;

use App\Models\RemovalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the configured admin address when a new account/data removal request
 * arrives from a public page. Low-volume, transient alert — admins action the
 * request from the RemovalRequestTable inbox.
 */
class RemovalRequestReceivedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly RemovalRequest $removalRequest) {}

    public function build(): self
    {
        return $this
            ->subject(__('removal.email.subject', [
                'type' => __('removal.'.$this->removalRequest->type.'.title'),
            ]))
            ->view('mail.removal.request-received')
            ->with(['request' => $this->removalRequest]);
    }
}
