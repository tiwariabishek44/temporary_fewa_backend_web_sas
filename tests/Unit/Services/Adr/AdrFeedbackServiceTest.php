<?php

namespace Tests\Unit\Services\Adr;

use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\Member;
use App\Models\Notification;
use App\Models\User;
use App\Services\Adr\AdrFeedbackService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdrFeedbackServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_creates_feedback_row_and_transitions_status_to_under_review(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create(['member_id' => $member->id, 'status' => 'submitted']);
        $admin = AdminUser::factory()->create();

        $svc = app(AdrFeedbackService::class);
        $feedback = $svc->send($report, $admin, 'Please confirm the dose.');

        $this->assertSame('Please confirm the dose.', $feedback->message);
        $this->assertSame('under_review', $report->fresh()->status);

        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'adr.feedback')
            ->count());
    }

    public function test_send_does_not_change_status_when_already_reviewed(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->reviewed()->create(['member_id' => $member->id]);
        $admin = AdminUser::factory()->create();

        app(AdrFeedbackService::class)->send($report, $admin, 'Late note.');

        $this->assertSame('reviewed', $report->fresh()->status);
    }

    public function test_mark_reviewed_transitions_and_fires_closed_notification(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->underReview()->create(['member_id' => $member->id]);

        app(AdrFeedbackService::class)->markReviewed($report);

        $report->refresh();
        $this->assertSame('reviewed', $report->status);
        $this->assertNotNull($report->reviewed_at);

        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'adr.report_closed')
            ->count());
    }
}
