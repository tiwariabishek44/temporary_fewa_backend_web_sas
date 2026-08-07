<?php

namespace App\Services\Adr;

use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\AdrReportFeedback;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\DB;

class AdrFeedbackService
{
    public function __construct(
        private ?NotificationDispatcher $dispatcher = null,
    ) {
        $this->dispatcher ??= app(NotificationDispatcher::class);
    }

    /**
     * Persist a feedback message from an admin and notify the reporting member.
     *
     * Side-effects:
     *   - Creates an AdrReportFeedback row.
     *   - Transitions the report status from 'submitted' → 'under_review' (only
     *     if the current status is 'submitted'; already-reviewed reports are
     *     left unchanged).
     *   - Dispatches an in-app + push notification (topic: adr.feedback) to
     *     the report's owner via NotificationDispatcher (mobile inbox).
     */
    public function send(AdrReport $report, AdminUser $admin, string $message): AdrReportFeedback
    {
        return DB::transaction(function () use ($report, $admin, $message) {
            $feedback = AdrReportFeedback::create([
                'adr_report_id' => $report->id,
                'admin_user_id' => $admin->id,
                'message' => $message,
            ]);

            if ($report->status === 'submitted') {
                $report->status = 'under_review';
                $report->save();
            }

            $this->dispatchFeedbackReceived($report, $feedback);

            return $feedback;
        });
    }

    /**
     * Mark a report as reviewed (terminal status) and notify the reporter
     * via NotificationDispatcher (in-app + push).
     */
    public function markReviewed(AdrReport $report): void
    {
        DB::transaction(function () use ($report) {
            $report->status = 'reviewed';
            $report->reviewed_at = now();
            $report->save();

            $this->dispatchReportClosed($report);
        });
    }

    private function dispatchFeedbackReceived(AdrReport $report, AdrReportFeedback $feedback): void
    {
        $user = $report->member?->user;
        if ($user === null) {
            return;
        }

        $preview = mb_substr($feedback->message, 0, 80);

        $this->dispatcher->dispatch([
            'user_id' => $user->id,
            'topic' => 'adr',
            'type' => 'adr.feedback',
            'title_en' => 'New feedback on your ADR report',
            'title_ne' => 'तपाईंको ADR प्रतिवेदनमा नयाँ प्रतिक्रिया',
            'body_en' => $preview,
            'body_ne' => $preview,
            'link' => '/adr/reports/'.$report->tracking_id,
            'data' => [
                'tracking_id' => $report->tracking_id,
                'preview' => $preview,
            ],
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }

    private function dispatchReportClosed(AdrReport $report): void
    {
        $user = $report->member?->user;
        if ($user === null) {
            return;
        }

        $this->dispatcher->dispatch([
            'user_id' => $user->id,
            'topic' => 'adr',
            'type' => 'adr.report_closed',
            'title_en' => 'Your ADR report has been reviewed',
            'title_ne' => 'तपाईंको ADR प्रतिवेदन समीक्षा गरिएको छ',
            'body_en' => 'Your ADR report has been reviewed and closed.',
            'body_ne' => 'तपाईंको ADR प्रतिवेदन समीक्षा गरी बन्द गरिएको छ।',
            'link' => '/adr/reports/'.$report->tracking_id,
            'data' => [
                'tracking_id' => $report->tracking_id,
            ],
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
