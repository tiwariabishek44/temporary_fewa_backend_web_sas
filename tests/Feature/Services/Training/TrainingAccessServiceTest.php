<?php

namespace Tests\Feature\Services\Training;

use App\Models\Member;
use App\Models\Training;
use App\Models\User;
use App\Services\Training\TrainingAccessService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingAccessServiceTest extends TestCase
{
    use RefreshDatabase;

    private TrainingAccessService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(TrainingAccessService::class);
    }

    public function test_unpublished_training_is_never_visible(): void
    {
        $training = Training::factory()->unpublished()->public()->create();

        $this->assertFalse($this->service->canView(null, $training));
        $this->assertFalse($this->service->canView(User::factory()->create(), $training));
    }

    public function test_public_tier_visible_to_anyone(): void
    {
        $training = Training::factory()->public()->create();

        $this->assertTrue($this->service->canView(null, $training));
        $this->assertTrue($this->service->canView(User::factory()->create(), $training));
    }

    public function test_registered_tier_blocks_anonymous_allows_logged_in(): void
    {
        $training = Training::factory()->registered()->create();

        $this->assertFalse($this->service->canView(null, $training));
        $this->assertTrue($this->service->canView(User::factory()->create(), $training));
    }

    public function test_member_tier_requires_member_record(): void
    {
        $training = Training::factory()->create(['access_tier' => Training::TIER_MEMBER]);

        $nonMember = User::factory()->create();
        $memberUser = User::factory()->create();
        Member::factory()->create(['user_id' => $memberUser->id]);

        $this->assertFalse($this->service->canView(null, $training));
        $this->assertFalse($this->service->canView($nonMember, $training));
        $this->assertTrue($this->service->canView($memberUser->fresh(), $training));
    }

    public function test_can_enroll_requires_login_for_all_tiers(): void
    {
        $public = Training::factory()->public()->create();
        $registered = Training::factory()->registered()->create();
        $member = Training::factory()->create(['access_tier' => Training::TIER_MEMBER]);

        $this->assertFalse($this->service->canEnroll(null, $public));
        $this->assertFalse($this->service->canEnroll(null, $registered));
        $this->assertFalse($this->service->canEnroll(null, $member));
    }

    public function test_can_enroll_member_tier_requires_member_record(): void
    {
        $training = Training::factory()->create(['access_tier' => Training::TIER_MEMBER]);

        $nonMember = User::factory()->create();
        $memberUser = User::factory()->create();
        Member::factory()->create(['user_id' => $memberUser->id]);

        $this->assertFalse($this->service->canEnroll($nonMember, $training));
        $this->assertTrue($this->service->canEnroll($memberUser->fresh(), $training));
    }
}
