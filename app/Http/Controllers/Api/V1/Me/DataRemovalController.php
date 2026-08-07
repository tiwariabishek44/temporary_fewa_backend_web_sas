<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Actions\Account\DeactivatePublicDataAction;
use App\Actions\Account\NotifyAdminsOfRemovalRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Me\DataRemovalRequest;
use App\Models\RemovalRequest;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * In-app DATA removal (Google Play data-deletion compliance).
 *
 * POST /api/v1/me/data-removal — an authenticated user requests removal of their
 * own PUBLIC data from inside the app. Previously the app's data-removal tile
 * had to bounce the user out to the public /data-deletion web form because no
 * API existed; this closes that gap. Mirrors {@see DeleteAccountController}.
 *
 * Behaviour:
 * 1. Files a PENDING data-removal request in the admin inbox
 *    (App\Livewire\Admin\Cms\RemovalRequestTable) — nothing is hard-deleted here;
 *    an admin actions anything destructive after review.
 * 2. Immediately runs the REVERSIBLE public-data hide
 *    ({@see DeactivatePublicDataAction}): business listings are unlisted and the
 *    members-directory row is hidden. The account stays fully active and usable
 *    (login, tokens, membership untouched), so a mis-tap is recoverable.
 * 3. Notifies admins by email, the same way the public web form does.
 *
 * No password re-confirmation — see {@see DataRemovalRequest} for the rationale.
 *
 * Idempotent: a second call while a data-removal request is still open (pending /
 * in_progress) re-uses the existing request instead of stacking duplicates, which
 * also makes it spam-resistant. There is no DB unique constraint — dedupe is done
 * here in app code, exactly as the account flow does it.
 *
 * Response: `data` = `{ requested: true, status: 'pending' }`.
 */
class DataRemovalController extends Controller
{
    public function __invoke(
        DataRemovalRequest $request,
        DeactivatePublicDataAction $deactivate,
        NotifyAdminsOfRemovalRequest $notifyAdmins,
    ): JsonResponse {
        $user = $request->user();

        // Dedupe: re-use any still-open DATA removal request for this user
        // (matched by id, or by the phone/email they registered with) instead of
        // stacking a second pending row. Scoped to TYPE_DATA so it never collides
        // with an open account-removal request — the two are independent.
        $existing = RemovalRequest::query()
            ->where('type', RemovalRequest::TYPE_DATA)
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
            $removalRequest = RemovalRequest::create([
                'type' => RemovalRequest::TYPE_DATA,
                'name' => $user->name,
                // phone is a NOT NULL string(25) column but users.phone is
                // nullable — fall back to a safe non-empty placeholder so the
                // insert never violates the constraint.
                'phone' => $user->phone ?: 'app-user',
                'email' => $user->email,
                'reason' => $request->input('reason') ?: 'In-app data removal request',
                'status' => RemovalRequest::STATUS_PENDING,
                'matched_user_id' => $user->id,
                'ip_address' => $request->ip(),
                'submitted_at' => now(),
            ]);

            // Only alert on a genuinely NEW request — a deduped repeat call must
            // not re-spam the admin inbox.
            $notifyAdmins($removalRequest);
        }

        // Reversible public-data hide runs immediately so the user's public
        // footprint disappears right away while anything destructive waits for
        // admin review. The account stays active + usable.
        $deactivate($user);

        return ApiResponse::success([
            'requested' => true,
            // Reflect the real status of the open request when one was reused
            // (it may already be in_progress); a freshly-created one is pending.
            'status' => $existing?->status ?? RemovalRequest::STATUS_PENDING,
        ]);
    }
}
