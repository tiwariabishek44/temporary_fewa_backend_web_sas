<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Actions\Account\DeactivatePublicDataAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Me\DeleteAccountRequest;
use App\Models\RemovalRequest;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * AC-ACC-1 — In-app account deletion (Apple Guideline 5.1.1(v) / Google Play).
 *
 * DELETE /api/v1/me/account — an authenticated user requests deletion of their
 * OWN account from inside the app. The DeleteAccountRequest re-confirms the
 * current password (a stolen token alone cannot trigger this).
 *
 * Behaviour (changed): this NO LONGER hard-anonymizes the user immediately.
 * Instead it FILES AN ADMIN REMOVAL REQUEST (reusing the existing account/data
 * removal feature) so the destructive {@see \App\Actions\Account\AnonymizeUserAction}
 * stays admin-approved (run from App\Livewire\Admin\Cms\RemovalRequestTable).
 * Only the REVERSIBLE public-data hide runs immediately: business listings are
 * unlisted and the member directory row is hidden ({@see DeactivatePublicDataAction}).
 * The account itself stays active + usable (login + tokens intact) until an
 * admin actions the request — so a mis-tap is recoverable, and the visible
 * footprint disappears right away.
 *
 * Idempotent: a second call while an account-removal request is still open
 * (pending / in_progress) re-uses the existing request instead of stacking
 * duplicates. There is no DB unique constraint — dedupe is done here in app code.
 *
 * Response: `data` = `{ requested: true, status: 'pending', deleted: true }`.
 * `deleted: true` is retained for backward-compatibility with any client that
 * still inspects that flag; the mobile apps treat ANY HTTP 2xx as success and
 * then clear the local session (the actual anonymization is async/admin-gated).
 */
class DeleteAccountController extends Controller
{
    public function __invoke(DeleteAccountRequest $request, DeactivatePublicDataAction $deactivate): JsonResponse
    {
        $user = $request->user();

        // Dedupe: re-use any still-open account-removal request for this user
        // (matched by id, or by the phone/email they registered with) instead
        // of stacking a second pending row. No unique constraint exists on the
        // table, so the dedupe is enforced here in app code.
        $existing = RemovalRequest::query()
            ->where('type', RemovalRequest::TYPE_ACCOUNT)
            ->where(function ($query) use ($user): void {
                $query->where('matched_user_id', $user->id)
                    ->when(filled($user->phone), fn ($q) => $q->orWhere('phone', $user->phone))
                    ->when(filled($user->email), fn ($q) => $q->orWhere('email', $user->email));
            })
            ->whereIn('status', [
                RemovalRequest::STATUS_PENDING,
                RemovalRequest::STATUS_IN_PROGRESS,
            ])
            ->first();

        if ($existing === null) {
            RemovalRequest::create([
                'type' => RemovalRequest::TYPE_ACCOUNT,
                'name' => $user->name,
                // phone is a NOT NULL string(25) column but users.phone is
                // nullable — fall back to a safe non-empty placeholder so the
                // insert never violates the constraint.
                'phone' => $user->phone ?: 'app-user',
                'email' => $user->email,
                'reason' => $request->input('reason') ?: 'In-app account deletion request',
                'status' => RemovalRequest::STATUS_PENDING,
                'matched_user_id' => $user->id,
                'ip_address' => $request->ip(),
                'submitted_at' => now(),
            ]);
        }

        // Reversible public-data hide runs immediately so the user's public
        // footprint disappears right away while the destructive anonymization
        // waits for admin approval. The account stays active + usable.
        $deactivate($user);

        return ApiResponse::success([
            'requested' => true,
            // Reflect the real status of the open request when one was reused
            // (it may already be in_progress); a freshly-created one is pending.
            'status' => $existing?->status ?? RemovalRequest::STATUS_PENDING,
            'deleted' => true,
        ]);
    }
}
