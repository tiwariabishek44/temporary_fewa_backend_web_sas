<?php

namespace Tests\Feature\Api\V1\Me;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PharmacyDdaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant API routes are guarded by central-domain prevention + tenancy
        // initialisation. PHPUnit's HTTP test client hits 127.0.0.1, which the
        // central guard would 404 before our routes can match. Bypass mirrors
        // the pattern used by other tenant API tests (e.g. Adr\ModuleGatingTest).
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_show_returns_null_when_no_row_exists(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/pharmacy-dda');

        $response->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('data', null);
    }

    public function test_show_returns_existing_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-100',
            'pharmacist_in_charge_name' => 'Ram Sharma',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/pharmacy-dda');

        $response->assertOk()
            ->assertJsonPath('data.dda_license_no', 'DDA-100')
            ->assertJsonPath('data.pharmacist_in_charge_name', 'Ram Sharma');
    }

    public function test_update_creates_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'dda_license_no' => 'DDA-200',
            'pharmacist_in_charge_name' => 'Sita Rai',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.dda_license_no', 'DDA-200')
            ->assertJsonPath('data.pharmacist_in_charge_name', 'Sita Rai');

        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-200',
        ]);
    }

    public function test_update_updates_existing_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-OLD',
            'pharmacist_in_charge_name' => 'Old',
        ]);

        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'dda_license_no' => 'DDA-NEW',
            'pharmacist_in_charge_name' => 'New',
        ])->assertOk();

        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-NEW',
            'pharmacist_in_charge_name' => 'New',
        ]);
        $this->assertSame(1, PharmacyDdaInfo::where('member_id', $member->id)->count());
    }

    public function test_show_returns_next_renewal_date_as_iso_date(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-RD',
            'next_renewal_date' => '2027-05-09',
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/pharmacy-dda')
            ->assertOk()
            ->assertJsonPath('data.next_renewal_date', '2027-05-09');
    }

    public function test_show_returns_null_next_renewal_date_when_unset(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-NULL',
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/pharmacy-dda')
            ->assertOk()
            ->assertJsonPath('data.next_renewal_date', null);
    }

    public function test_update_persists_next_renewal_date(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'dda_license_no' => 'DDA-300',
            'next_renewal_date' => '2028-02-29',
        ])
            ->assertOk()
            ->assertJsonPath('data.next_renewal_date', '2028-02-29');

        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'next_renewal_date' => '2028-02-29',
        ]);
    }

    public function test_update_allows_null_next_renewal_date_to_clear(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-CLR',
            'next_renewal_date' => '2027-01-01',
        ]);

        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'dda_license_no' => 'DDA-CLR',
            'next_renewal_date' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.next_renewal_date', null);

        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'next_renewal_date' => null,
        ]);
    }

    public function test_update_rejects_non_date_next_renewal_date(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'dda_license_no' => 'DDA-BAD',
            'next_renewal_date' => 'not-a-date',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['next_renewal_date']]]);
    }

    public function test_update_requires_dda_license_no(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'pharmacist_in_charge_name' => 'Only Name',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['dda_license_no']]]);
    }

    public function test_update_rejects_oversized_values(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'dda_license_no' => str_repeat('A', 65),
            'pharmacist_in_charge_name' => str_repeat('N', 256),
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['dda_license_no', 'pharmacist_in_charge_name']]]);
    }

    public function test_unauthenticated_show_returns_401(): void
    {
        $this->getJson('/api/v1/me/pharmacy-dda')->assertStatus(401);
    }

    public function test_unauthenticated_update_returns_401(): void
    {
        $this->patchJson('/api/v1/me/pharmacy-dda', ['dda_license_no' => 'X'])->assertStatus(401);
    }

    public function test_non_member_user_receives_404(): void
    {
        $user = User::factory()->create(); // no Member row

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/pharmacy-dda')
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_PHARMACY_MEMBER');
    }
}
