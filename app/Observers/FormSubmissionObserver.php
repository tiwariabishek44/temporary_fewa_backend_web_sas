<?php

namespace App\Observers;

use App\Models\FormSubmission;
use App\Services\Membership\FormMembershipRouter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Event-driven bridge: when a submission is created for a form flagged
 * `feeds_membership`, auto-route it into a `pending_review` MembershipRequest.
 *
 * A PLAIN (not after-commit) observer on purpose: the only path that persists a
 * submission inside a transaction is FormSubmissionService::persistUnderCap(),
 * which decides the cap and either returns null WITHOUT inserting or inserts and
 * commits — it never creates-then-rolls-back, so there is no rollback for the
 * re-filed bytes/User/request to be stranded against. Running synchronously also
 * keeps the flow testable under RefreshDatabase (whose wrapping transaction never
 * commits, so an after-commit handler would never fire in tests).
 *
 * The router is idempotent (source_form_submission_id) and this handler swallows
 * any failure (logged) so a membership-routing hiccup never breaks the public
 * submit — the submission row is the authoritative record either way.
 */
class FormSubmissionObserver
{
    public function created(FormSubmission $submission): void
    {
        $form = $submission->form;

        if (! $form || empty(($form->settings ?? [])['feeds_membership'])) {
            return;
        }

        try {
            app(FormMembershipRouter::class)->route($submission);
        } catch (\Throwable $e) {
            // Surface the failure to the admin (SubmissionsTable renders
            // routing_status) with an error id that correlates to the log — the
            // applicant may still see success, but the drop is never silent.
            $errorId = (string) Str::uuid();

            try {
                $submission->forceFill([
                    'routing_status' => FormMembershipRouter::STATUS_ERROR,
                    'routing_note' => 'Routing failed (ref '.$errorId.'). See logs.',
                ])->save();
            } catch (\Throwable) {
                // never let the signal write itself break the submit
            }

            Log::error('Form→membership auto-route failed (ref '.$errorId.') for submission '.$submission->id.': '.$e->getMessage(), [
                'error_id' => $errorId,
                'submission_id' => $submission->id,
                'form_id' => $submission->form_id,
                'exception' => $e,
            ]);
        }
    }
}
