<?php

namespace Tests\Feature\Api\V1\Training;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\CertificateTemplate;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingEnrollmentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.training'],
            ['value_bool' => true]
        );

        // systemActor() in the service needs at least one AdminUser.
        AdminUser::factory()->create();
    }

    public function test_anonymous_cannot_enroll(): void
    {
        $training = Training::factory()->public()->create();

        $this->postJson("/api/v1/training/{$training->slug}/enroll")
            ->assertStatus(401);
    }

    public function test_member_tier_blocks_non_member_enroll(): void
    {
        $training = Training::factory()->create(['access_tier' => Training::TIER_MEMBER]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/training/{$training->slug}/enroll")
            ->assertForbidden();
    }

    public function test_registered_user_can_enroll_and_call_is_idempotent(): void
    {
        $training = Training::factory()->registered()->create();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/training/{$training->slug}/enroll")->assertOk();
        $this->postJson("/api/v1/training/{$training->slug}/enroll")->assertOk();

        $this->assertSame(
            1,
            TrainingEnrollment::query()
                ->where('training_id', $training->id)
                ->where('user_id', $user->id)
                ->count()
        );
    }

    public function test_complete_sets_completion_and_returns_certificate_link_when_template(): void
    {
        $template = CertificateTemplate::factory()->create();
        $training = Training::factory()->registered()->create(['certificate_template_id' => $template->id]);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/training/{$training->slug}/enroll")->assertOk();
        $enrollment = TrainingEnrollment::query()->firstOrFail();

        $response = $this->postJson("/api/v1/training/enrollments/{$enrollment->id}/complete")
            ->assertOk();

        $this->assertNotNull($response->json('data.completed_at'));
        $this->assertNotNull($response->json('data.certificate_issue_id'));
    }

    public function test_my_enrollments_lists_only_current_user(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $training = Training::factory()->registered()->create();

        TrainingEnrollment::factory()->create(['user_id' => $me->id, 'training_id' => $training->id]);
        TrainingEnrollment::factory()->create(['user_id' => $other->id, 'training_id' => $training->id]);

        Sanctum::actingAs($me);

        $this->getJson('/api/v1/training/enrollments')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
    }

    public function test_complete_only_works_for_own_enrollment(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $training = Training::factory()->registered()->create();
        $enrollment = TrainingEnrollment::factory()->create([
            'user_id' => $owner->id,
            'training_id' => $training->id,
        ]);

        Sanctum::actingAs($other);

        $this->postJson("/api/v1/training/enrollments/{$enrollment->id}/complete")
            ->assertForbidden();
    }
}
