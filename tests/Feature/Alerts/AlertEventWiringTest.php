<?php

namespace Tests\Feature\Alerts;

use App\Events\Alerts\AlertPublished;
use App\Services\Alerts\AlertDispatcher;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Proves the alerts fan-out is actually wired end-to-end at the event layer:
 * AlertPublisher::publish() dispatches AlertPublished, and AlertDispatcher must
 * be a registered listener for it. Before wiring, the listener lived under
 * app/Services/Alerts (outside auto-discovery) with no registration, so the
 * whole feature was dormant. No DB needed — this asserts registration only.
 */
class AlertEventWiringTest extends TestCase
{
    public function test_alert_dispatcher_is_registered_for_alert_published(): void
    {
        Event::fake();

        Event::assertListening(AlertPublished::class, AlertDispatcher::class);
    }

    public function test_alert_published_has_at_least_one_listener(): void
    {
        // Belt-and-suspenders against a future refactor silently dropping the
        // registration: the real dispatcher must report a listener for the event.
        $this->assertTrue(Event::hasListeners(AlertPublished::class));
    }
}
