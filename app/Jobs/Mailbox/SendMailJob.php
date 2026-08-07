<?php

namespace App\Jobs\Mailbox;

use App\Models\MailMessage;
use App\Services\Mailbox\AdminMailService;
use App\Services\Mailbox\ContactService;
use App\Services\Mailbox\MailTrackingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        private readonly int $mailMessageId,
    ) {
        // High-priority queue so sends aren't blocked by slow IMAP syncs
        $this->onQueue('mail');
    }

    public function handle(
        AdminMailService $mailService,
        MailTrackingService $trackingService,
        ContactService $contactService,
    ): void {
        $message = MailMessage::with('adminUser.mailAccount')->findOrFail($this->mailMessageId);
        $account = $message->adminUser->mailAccount;

        if (! $account) {
            $message->update([
                'status' => 'failed',
                'error_message' => 'No mail account configured.',
            ]);

            return;
        }

        $message->update(['status' => 'sending']);

        try {
            // Inject tracking pixel and rewrite links
            if ($message->body_html && $message->tracking_hash) {
                $html = $trackingService->injectTrackingPixel($message->body_html, $message->tracking_hash);
                $html = $trackingService->rewriteLinks($html, $message->tracking_hash);
                $message->body_html = $html;
            }

            // Send via admin's SMTP
            $mailService->send($account, $message);

            $message->update([
                'status' => 'sent',
                'sent_at' => now(),
                'error_message' => null,
            ]);

            // Auto-add external recipients to contacts
            $contactService->autoAddFromRecipients(
                $message->adminUser,
                $message->to_json,
                $message->cc_json,
            );
        } catch (Throwable $e) {
            Log::error('Failed to send mail', [
                'mail_message_id' => $message->id,
                'admin_user_id' => $message->admin_user_id,
                'error' => $e->getMessage(),
            ]);

            $message->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            throw $e; // Re-throw for retry
        }
    }
}
