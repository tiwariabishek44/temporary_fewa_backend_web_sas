<?php

namespace App\Actions\Account;

use App\Mail\RemovalRequestReceivedMail;
use App\Models\RemovalRequest;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Email the configured admin address about a new removal request.
 *
 * Extracted verbatim from PublicRemovalRequestController::notifyAdmins so the
 * public web form and the in-app API share ONE alert path (previously the web
 * form was the only caller, so an API-filed request reached admins only via the
 * in-panel badge). Behaviour is unchanged for the web form.
 *
 * Admins are AdminUser rows on the `admin` guard with no user-scoped in-app
 * inbox, so the working alert channel here is email: the dedicated removal
 * notify address if set, otherwise the org email. The authoritative,
 * mail-independent signal is the pending-count badge on the admin "Removal
 * requests" nav link (this email is just a heads-up). Failures must never break
 * the submission, so we swallow + log them — and a missing recipient is logged
 * (never a silent no-op) so the gap is at least traceable in the logs.
 */
class NotifyAdminsOfRemovalRequest
{
    public function __invoke(RemovalRequest $removalRequest): void
    {
        $address = Settings::get('removal.notify_email') ?: Settings::get('org.email');

        if (! filled($address)) {
            // No recipient configured. Don't silently swallow it — leave a trace
            // so the missing-config gap is visible. The in-panel badge still
            // surfaces the request regardless of email.
            Log::warning('Removal request received but no admin alert address is configured.', [
                'removal_request_id' => $removalRequest->id,
                'type' => $removalRequest->type,
            ]);

            return;
        }

        try {
            Mail::to($address)->queue(new RemovalRequestReceivedMail($removalRequest));
        } catch (\Throwable $e) {
            Log::warning('Failed to queue removal-request admin email.', [
                'removal_request_id' => $removalRequest->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
