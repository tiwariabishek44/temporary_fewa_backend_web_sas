<?php

namespace App\Events\Alerts;

use App\Models\Alert;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired by App\Services\Alerts\AlertPublisher when an alert transitions to
 * ACTIVE (member submission in a post-moderated branch, or admin approve /
 * compose). App\Services\Alerts\AlertDispatcher fans the alert out to the FCM
 * topic in response.
 *
 * NOTE: this class was previously referenced by AlertPublisher + AlertDispatcher
 * but did not exist — AlertPublisher::publish() would fatal with a
 * "class not found" the moment an alert was published. Reinstated so the
 * publish path no longer throws. The listener (AlertDispatcher) is NOT yet
 * auto-discovered because it lives under app/Services, not app/Listeners — the
 * feature remains dormant until that wiring is added.
 */
class AlertPublished
{
    use Dispatchable, SerializesModels;

    public function __construct(public Alert $alert) {}
}
