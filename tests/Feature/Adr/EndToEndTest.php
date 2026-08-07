<?php

namespace Tests\Feature\Adr;

use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\AppSetting;
use App\Models\Member;
use App\Models\Notification;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use App\Services\Adr\AdrFeedbackService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class EndToEndTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Bypass tenant domain detection so routes + controllers can be tested
        // in isolation without a real tenant domain. Seed adr_reporting = true
        // so CheckModuleEnabled middleware allows all requests through.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    public function test_full_cycle_submit_review_close(): void
    {
        Storage::fake('private');

        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'is_active' => true,
        ]);
        PharmacyDdaInfo::factory()->create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-XYZ',
        ]);

        // 1. Pharmacy submits via API
        Sanctum::actingAs($user);
        $payload = [
            'patient_initials' => 'ABC',
            'patient_age' => 35,
            'patient_gender' => 'male',
            'drug_name' => 'Paracetamol',
            'reaction_description' => 'Skin rash.',
            'seriousness' => 'non_serious',
            'attachments' => [UploadedFile::fake()->image('rash.jpg')],
        ];
        $tid = $this->postJson('/api/v1/adr/reports', $payload)
            ->assertCreated()
            ->json('data.tracking_id');

        $this->assertNotNull($tid);
        $this->assertMatchesRegularExpression('/^ADR-\d{4}-\d{6}$/', $tid);

        // 2. Pharmacy sees it in the list
        $this->getJson('/api/v1/adr/reports')
            ->assertOk()
            ->assertJsonPath('data.0.tracking_id', $tid);

        // 3. Admin sends feedback (using service directly to avoid Livewire boot)
        $report = AdrReport::where('tracking_id', $tid)->firstOrFail();
        $admin = AdminUser::factory()->create();
        app(AdrFeedbackService::class)->send($report, $admin, 'Confirm dose?');

        // 4. Pharmacy sees status flipped + feedback in detail
        $this->getJson("/api/v1/adr/reports/{$tid}")
            ->assertOk()
            ->assertJsonPath('data.status', 'under_review')
            ->assertJsonPath('data.feedback.0.message', 'Confirm dose?');

        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'adr.feedback')
            ->count());

        // 5. Admin marks reviewed
        app(AdrFeedbackService::class)->markReviewed($report->fresh());

        $this->getJson("/api/v1/adr/reports/{$tid}")
            ->assertOk()
            ->assertJsonPath('data.status', 'reviewed');

        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'adr.report_closed')
            ->count());

        // 6. Pharmacy can mark feedback as read
        $this->postJson("/api/v1/adr/reports/{$tid}/feedback/read")
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }
}
