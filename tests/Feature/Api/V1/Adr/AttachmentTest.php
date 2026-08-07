<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AdrReport;
use App\Models\AdrReportAttachment;
use App\Models\AppSetting;
use App\Models\Member;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AttachmentTest extends TestCase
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

    public function test_owner_gets_signed_url_for_their_attachment(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create(['member_id' => $member->id]);
        $att = AdrReportAttachment::factory()->create([
            'adr_report_id' => $report->id,
            'path' => 'adr/reports/'.$report->id.'/foo.jpg',
            'original_name' => 'foo.jpg',
            'mime_type' => 'image/jpeg',
        ]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/adr/reports/{$report->tracking_id}/attachments/{$att->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['url', 'expires_at', 'mime_type', 'original_name']])
            ->assertJsonPath('data.original_name', 'foo.jpg');
    }

    public function test_attachment_for_other_members_report_returns_404(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $otherReport = AdrReport::factory()->create();
        $att = AdrReportAttachment::factory()->create(['adr_report_id' => $otherReport->id]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/adr/reports/{$otherReport->tracking_id}/attachments/{$att->id}")
            ->assertStatus(404);
    }
}
