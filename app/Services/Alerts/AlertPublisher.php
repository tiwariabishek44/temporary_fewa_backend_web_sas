<?php

namespace App\Services\Alerts;

use App\Events\Alerts\AlertPublished;
use App\Models\Alert;
use App\Models\AlertAuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Single transition point for publishing an alert. Used by:
 *
 *   - The API controller when a member submits in a post-moderated branch
 *     (status goes pending → active immediately).
 *   - The Livewire admin "Approve" action in pre-moderated branches.
 *   - The Livewire admin "Compose" action when an admin authors directly.
 *
 * Sets published_at, computes expires_at from settings, and dispatches the
 * AlertPublished event so the dispatcher can fan out the FCM push.
 */
class AlertPublisher
{
    public function publish(Alert $alert, ?int $actorAdminUserId = null, ?int $actorUserId = null): Alert
    {
        if ($alert->status === Alert::STATUS_ACTIVE) {
            return $alert;
        }

        DB::transaction(function () use ($alert, $actorAdminUserId, $actorUserId): void {
            $now = Carbon::now();
            $alert->status = Alert::STATUS_ACTIVE;
            $alert->published_at = $alert->published_at ?? $now;
            $alert->expires_at = $now->copy()->addDays(AlertSettings::archiveAfterDays());
            $alert->save();

            AlertAuditLog::create([
                'alert_id' => $alert->id,
                'actor_admin_user_id' => $actorAdminUserId,
                'actor_user_id' => $actorUserId,
                'action' => $actorAdminUserId !== null
                    ? AlertAuditLog::ACTION_APPROVED
                    : AlertAuditLog::ACTION_SUBMITTED,
            ]);
        });

        AlertPublished::dispatch($alert->fresh());

        return $alert;
    }
}
