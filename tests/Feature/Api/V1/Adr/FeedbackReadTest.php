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

class FeedbackReadTest extends TestCase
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

    public function test_marks_unread_feedback_as_read(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create(['member_id' => $member->id]);
        $admin = AdminUser::factory()->create();

        AdrReportFeedback::factory()->count(2)->create([
            'adr_report_id' => $report->id,
            'admin_user_id' => $admin->id,
            'read_at' => null,
        ]);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/adr/reports/{$report->tracking_id}/feedback/read")
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        $this->assertSame(0, AdrReportFeedback::where('adr_report_id', $report->id)->whereNull('read_at')->count());
    }
}
