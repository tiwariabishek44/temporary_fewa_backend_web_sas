<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AdrReport;
use App\Models\AdrReportFeedback;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Member;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ShowReportTest extends TestCase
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
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    public function test_owner_can_view_full_resource_with_feedback(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create(['member_id' => $member->id]);
        $adminUser = AdminUser::factory()->create(['name' => 'Dr. Reviewer']);
        AdrReportFeedback::factory()->create([
            'adr_report_id' => $report->id,
            'admin_user_id' => $adminUser->id,
            'message' => 'Could you confirm the dose?',
            'read_at' => null,
        ]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/adr/reports/{$report->tracking_id}")
            ->assertOk()
            ->assertJsonPath('data.tracking_id', $report->tracking_id)
            ->assertJsonPath('data.feedback.0.message', 'Could you confirm the dose?')
            // T10-001 + T10-002: assert mobile-required fields are present.
            ->assertJsonPath('data.id', $report->id)
            ->assertJsonPath('data.has_unread_feedback', true)
            ->assertJsonPath('data.pharmacy.member_id', $member->id)
            ->assertJsonPath('data.feedback.0.sender', 'Dr. Reviewer')
            ->assertJsonPath('data.feedback.0.from_admin_name', 'Dr. Reviewer')
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'tracking_id',
                    'has_unread_feedback',
                    'pharmacy' => ['member_id', 'name'],
                    'feedback' => [['id', 'message', 'sent_at', 'read_at', 'sender', 'from_admin_name']],
                ],
            ]);
    }

    public function test_has_unread_feedback_is_false_when_all_messages_read(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create(['member_id' => $member->id]);
        AdrReportFeedback::factory()->create([
            'adr_report_id' => $report->id,
            'admin_user_id' => AdminUser::factory()->create()->id,
            'message' => 'Already seen',
            'read_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/adr/reports/{$report->tracking_id}")
            ->assertOk()
            ->assertJsonPath('data.has_unread_feedback', false)
            ->assertJsonPath('data.feedback.0.read_at', fn ($v) => is_string($v) && $v !== '');
    }

    public function test_other_members_report_returns_404(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $report = AdrReport::factory()->create(); // belongs to a different member

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/adr/reports/{$report->tracking_id}")
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }
}
