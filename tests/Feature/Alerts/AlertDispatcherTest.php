<?php

namespace Tests\Feature\Alerts;

use App\Events\Alerts\AlertPublished;
use App\Models\Alert;
use App\Services\Alerts\AlertDispatcher;
use App\Services\Notifications\PushNotifier;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The AlertPublished → AlertDispatcher path used to throw a \Error because
 * PushNotifier::sendAlertToTopic did not exist, so every alert publish landed
 * in failed_jobs. These tests pin: (1) a transport failure is degraded, not
 * propagated; (2) a non-active alert is skipped entirely.
 */
class AlertDispatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatcher_degrades_when_topic_push_throws(): void
    {
        Log::spy();

        // PushNotifier whose topic send fails at the transport layer. The
        // broadened catch(\Throwable) must swallow it (log-and-continue).
        $push = new class extends PushNotifier
        {
            public function sendAlertToTopic(string $topic, string $title, string $body, array $data = [], string $severity = '', int $vibrationMs = 0): array
            {
                throw new \RuntimeException('fcm transport down');
            }
        };

        $alert = new Alert([
            'category' => 'flood',
            'severity' => 'high',
            'status' => Alert::STATUS_ACTIVE,
            'title_en' => 'Flood', 'title_ne' => '',
            'body_en' => 'Evacuate the area', 'body_ne' => '',
        ]);
        $alert->id = 42;

        // Must NOT throw.
        (new AlertDispatcher($push))->handle(new AlertPublished($alert));

        Log::shouldHaveReceived('warning')
            ->with('alerts.dispatch_failed', \Mockery::type('array'))
            ->once();
    }

    public function test_dispatcher_logs_programmer_error_at_error_level(): void
    {
        Log::spy();

        // A \Error (e.g. the original undefined-method bug) is a programmer
        // defect and must be logged at error level, not buried among transport
        // warnings — but still must not bubble out of the listener.
        $push = new class extends PushNotifier
        {
            public function sendAlertToTopic(string $topic, string $title, string $body, array $data = [], string $severity = '', int $vibrationMs = 0): array
            {
                throw new \Error('Call to undefined method');
            }
        };

        $alert = new Alert([
            'category' => 'flood',
            'severity' => 'high',
            'status' => Alert::STATUS_ACTIVE,
            'title_en' => 'Flood', 'title_ne' => '',
            'body_en' => 'Evacuate the area', 'body_ne' => '',
        ]);
        $alert->id = 99;

        (new AlertDispatcher($push))->handle(new AlertPublished($alert));

        Log::shouldHaveReceived('error')
            ->with('alerts.dispatch_failed', \Mockery::type('array'))
            ->once();
        Log::shouldNotHaveReceived('warning');
    }

    public function test_dispatcher_skips_non_active_alert(): void
    {
        $push = new class extends PushNotifier
        {
            public bool $called = false;

            public function sendAlertToTopic(string $topic, string $title, string $body, array $data = [], string $severity = '', int $vibrationMs = 0): array
            {
                $this->called = true;

                return [];
            }
        };

        $alert = new Alert([
            'category' => 'flood',
            'severity' => 'low',
            'status' => Alert::STATUS_PENDING,
            'title_en' => 'Draft', 'title_ne' => '',
            'body_en' => 'Body', 'body_ne' => '',
        ]);
        $alert->id = 1;

        (new AlertDispatcher($push))->handle(new AlertPublished($alert));

        $this->assertFalse($push->called, 'A non-active alert must not be pushed.');
    }
}
