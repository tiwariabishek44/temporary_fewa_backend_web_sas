<?php

namespace Tests\Feature\Services\Training;

use App\Models\AdminUser;
use App\Models\CertificateTemplate;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use App\Services\Training\TrainingEnrollmentService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingEnrollmentServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Ensure systemActor() can find a user.
        AdminUser::factory()->create();
    }

    public function test_enroll_creates_one_row_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        $training = Training::factory()->create();
        $service = app(TrainingEnrollmentService::class);

        $first = $service->enroll($user, $training);
        $second = $service->enroll($user, $training);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, TrainingEnrollment::count());

        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'training_enrolled')
            ->count());
    }

    public function test_enroll_sets_member_id_when_user_is_a_member(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        $training = Training::factory()->create();

        $enrollment = app(TrainingEnrollmentService::class)->enroll($user->fresh(), $training);

        $this->assertSame($member->id, $enrollment->member_id);
    }

    public function test_complete_sets_completed_at_and_issues_certificate(): void
    {
        $template = CertificateTemplate::factory()->create();
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);
        $training = Training::factory()->create(['certificate_template_id' => $template->id]);
        $service = app(TrainingEnrollmentService::class);

        $enrollment = $service->enroll($user->fresh(), $training);
        $completed = $service->complete($enrollment);

        $this->assertNotNull($completed->completed_at);
        $this->assertNotNull($completed->certificate_issue_id);

        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'training_completed')
            ->count());
    }

    public function test_complete_without_template_skips_certificate(): void
    {
        $user = User::factory()->create();
        $training = Training::factory()->create(['certificate_template_id' => null]);
        $service = app(TrainingEnrollmentService::class);

        $enrollment = $service->enroll($user, $training);
        $completed = $service->complete($enrollment);

        $this->assertNotNull($completed->completed_at);
        $this->assertNull($completed->certificate_issue_id);

        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'training_completed')
            ->count());
    }

    public function test_complete_is_idempotent(): void
    {
        $user = User::factory()->create();
        $training = Training::factory()->create(['certificate_template_id' => null]);
        $service = app(TrainingEnrollmentService::class);

        $enrollment = $service->enroll($user, $training);
        $firstCompletedAt = $service->complete($enrollment)->completed_at;
        $secondCompletedAt = $service->complete($enrollment->fresh())->completed_at;

        $this->assertEquals(
            $firstCompletedAt->toDateTimeString(),
            $secondCompletedAt->toDateTimeString()
        );

        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'training_completed')
            ->count());
    }
}
