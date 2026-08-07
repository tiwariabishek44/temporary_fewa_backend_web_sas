<?php

namespace App\Services\Alerts;

use App\Events\Alerts\AlertPublished;
use App\Models\Alert;
use App\Services\Notifications\PushNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Listener for AlertPublished — fans the alert out to the FCM topic
 * `alerts_all`. Sending is queued so a slow FCM call never blocks the
 * request that published the alert.
 */
class AlertDispatcher implements ShouldQueue
{
    public function __construct(private readonly PushNotifier $push) {}

    public function handle(AlertPublished $event): void
    {
        $alert = $event->alert;

        if ($alert->status !== Alert::STATUS_ACTIVE) {
            return;
        }

        $vibrationMs = AlertSettings::vibrationMs();

        $title = $alert->title_en !== '' ? $alert->title_en : $alert->title_ne;
        $body = $alert->body_en !== '' ? $alert->body_en : $alert->body_ne;

        $data = [
            'type' => 'alert',
            'alert_id' => (string) $alert->id,
            'category' => $alert->category,
            'severity' => $alert->severity,
        ];

        try {
            $this->push->sendAlertToTopic(
                self::topic(),
                $title,
                $this->trimBody($body),
                $data,
                $alert->severity,
                $vibrationMs,
            );
        } catch (\Throwable $e) {
            // Degrade, don't fail: a transport error (FCM rejection, timeout)
            // must not bubble out of the queued listener and dump the whole
            // alert publish into failed_jobs. But a \Error (undefined method,
            // TypeError — a real programmer bug, exactly the class of defect
            // this catch was widened to survive) is logged at error so it isn't
            // buried among transport warnings; expected transport failures stay
            // at warning.
            $context = [
                'alert_id' => $alert->id,
                'topic' => self::topic(),
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ];

            if ($e instanceof \Error) {
                Log::error('alerts.dispatch_failed', $context);
            } else {
                Log::warning('alerts.dispatch_failed', $context);
            }
        }
    }

    public static function topic(): string
    {
        return 'alerts_all';
    }

    private function trimBody(string $body): string
    {
        $stripped = trim(preg_replace('/\s+/', ' ', $body) ?? $body);
        if (mb_strlen($stripped) <= 240) {
            return $stripped;
        }

        return mb_substr($stripped, 0, 237).'…';
    }
}
