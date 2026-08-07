<?php

namespace App\Services\Alerts;

use App\Events\Alerts\AlertModerated;
use App\Models\Alert;
use App\Models\AlertAuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Admin moderation actions on an alert. Every method is transactional and
 * appends to alert_audit_log. State transitions:
 *
 *   pending ─approve─▶ active           (handled by AlertPublisher::publish)
 *   active  ─resolve─▶ resolved
 *   active  ─false_alarm─▶ false_alarm
 *   any     ─hide─▶ hidden
 *   hidden  ─restore─▶ (previous state captured in note)
 *   active  ─archive─▶ archived         (auto via AlertExpiryService)
 */
class AlertModerator
{
    public function hide(Alert $alert, int $actorAdminUserId, ?string $reason = null): Alert
    {
        $previous = $alert->status;

        DB::transaction(function () use ($alert, $actorAdminUserId, $reason, $previous): void {
            $alert->status = Alert::STATUS_HIDDEN;
            $alert->hidden_reason = $reason;
            $alert->save();

            AlertAuditLog::create([
                'alert_id' => $alert->id,
                'actor_admin_user_id' => $actorAdminUserId,
                'action' => AlertAuditLog::ACTION_HIDDEN,
                'note' => $reason !== null
                    ? "Hidden from {$previous}: {$reason}"
                    : "Hidden from {$previous}",
            ]);
        });

        AlertModerated::dispatch($alert->fresh(), AlertAuditLog::ACTION_HIDDEN, $actorAdminUserId);

        return $alert;
    }

    public function restore(Alert $alert, int $actorAdminUserId): Alert
    {
        DB::transaction(function () use ($alert, $actorAdminUserId): void {
            // Restoration target is `active` if the alert was published,
            // otherwise back to pending.
            $alert->status = $alert->published_at !== null
                ? Alert::STATUS_ACTIVE
                : Alert::STATUS_PENDING;
            $alert->hidden_reason = null;
            $alert->save();

            AlertAuditLog::create([
                'alert_id' => $alert->id,
                'actor_admin_user_id' => $actorAdminUserId,
                'action' => AlertAuditLog::ACTION_RESTORED,
                'note' => "Restored to {$alert->status}",
            ]);
        });

        AlertModerated::dispatch($alert->fresh(), AlertAuditLog::ACTION_RESTORED, $actorAdminUserId);

        return $alert;
    }

    public function markResolved(Alert $alert, ?int $actorAdminUserId = null, ?int $actorUserId = null, ?string $note = null): Alert
    {
        DB::transaction(function () use ($alert, $actorAdminUserId, $actorUserId, $note): void {
            $alert->status = Alert::STATUS_RESOLVED;
            $alert->resolved_at = Carbon::now();
            $alert->save();

            AlertAuditLog::create([
                'alert_id' => $alert->id,
                'actor_admin_user_id' => $actorAdminUserId,
                'actor_user_id' => $actorUserId,
                'action' => AlertAuditLog::ACTION_MARKED_RESOLVED,
                'note' => $note,
            ]);
        });

        AlertModerated::dispatch($alert->fresh(), AlertAuditLog::ACTION_MARKED_RESOLVED, $actorAdminUserId, $actorUserId);

        return $alert;
    }

    public function markFalseAlarm(Alert $alert, int $actorAdminUserId, ?string $note = null): Alert
    {
        DB::transaction(function () use ($alert, $actorAdminUserId, $note): void {
            $alert->status = Alert::STATUS_FALSE_ALARM;
            $alert->resolved_at = Carbon::now();
            $alert->save();

            AlertAuditLog::create([
                'alert_id' => $alert->id,
                'actor_admin_user_id' => $actorAdminUserId,
                'action' => AlertAuditLog::ACTION_MARKED_FALSE_ALARM,
                'note' => $note,
            ]);
        });

        AlertModerated::dispatch($alert->fresh(), AlertAuditLog::ACTION_MARKED_FALSE_ALARM, $actorAdminUserId);

        return $alert;
    }
}
