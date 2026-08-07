<?php

namespace Tests\Feature\Api\V1\Adr;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SubmitReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant API routes are domain-restricted; bypass tenancy guards so
        // route + controller logic can be tested in isolation.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    private function eligibleUser(): User
    {
        $user = User::factory()->create(['is_member' => true, 'name' => 'Test Pharmacy']);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id, 'dda_license_no' => 'DDA-XYZ']);
        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'patient_initials' => 'ABC',
            'patient_age' => 35,
            'patient_gender' => 'male',
            'drug_name' => 'Paracetamol',
            'reaction_description' => 'Skin rash and itching.',
            'seriousness' => 'non_serious',
        ], $overrides);
    }

    public function test_unauthenticated_returns_401(): void
    {
        $this->postJson('/api/v1/adr/reports', $this->payload())->assertStatus(401);
    }

    public function test_eligible_user_can_submit_and_receives_tracking_id(): void
    {
        Storage::fake('private');
        Sanctum::actingAs($this->eligibleUser());

        $response = $this->postJson('/api/v1/adr/reports', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('error', null)
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonStructure(['data' => ['tracking_id', 'status', 'submitted_at', 'report']]);

        $tid = $response->json('data.tracking_id');
        $this->assertMatchesRegularExpression('/^ADR-\d{4}-\d{6}$/', $tid);
    }

    public function test_validation_error_returns_422_with_error_envelope(): void
    {
        Sanctum::actingAs($this->eligibleUser());

        $this->postJson('/api/v1/adr/reports', $this->payload(['patient_age' => 'not-a-number']))
            ->assertStatus(422)
            ->assertJsonPath('data', null);
    }

    public function test_inactive_member_gets_403_membership_inactive(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/adr/reports', $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'MEMBERSHIP_INACTIVE');
    }

    public function test_member_without_dda_license_gets_403(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/adr/reports', $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'NO_DDA_LICENSE');
    }

    public function test_attachment_oversize_is_rejected(): void
    {
        Storage::fake('private');
        Sanctum::actingAs($this->eligibleUser());

        $bigFile = UploadedFile::fake()->create('big.pdf', 6000); // 6 MB > 5 MB cap

        $this->postJson('/api/v1/adr/reports', array_merge($this->payload(), ['attachments' => [$bigFile]]))
            ->assertStatus(422);
    }
}
