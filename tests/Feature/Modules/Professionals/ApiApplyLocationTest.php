<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\Province;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Apply / patchMe with the real province → district → local-level FK triple:
 * province + district required, local level optional, hierarchy enforced.
 */
class ApiApplyLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
        AppSetting::query()->updateOrCreate(['key' => 'modules.professionals'], ['value_bool' => true]);
    }

    /** @return array{0: Province, 1: District, 2: LocalLevel, 3: Province, 4: District} */
    private function seedTree(): array
    {
        $bagmati = Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $gandaki = Province::create(['name_en' => 'Gandaki', 'name_ne' => 'गण्डकी', 'is_active' => true]);

        $kathmandu = District::create(['province_id' => $bagmati->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'code' => 'KTM', 'is_active' => true]);
        $kaski = District::create(['province_id' => $gandaki->id, 'name_en' => 'Kaski', 'name_ne' => 'कास्की', 'code' => 'KSK', 'is_active' => true]);

        $ktmMetro = LocalLevel::create(['district_id' => $kathmandu->id, 'name_en' => 'Kathmandu Metropolitan', 'name_ne' => 'काठमाडौं महानगर', 'type' => 'metropolitan', 'is_active' => true]);

        return [$bagmati, $kathmandu, $ktmMetro, $gandaki, $kaski];
    }

    public function test_apply_persists_full_location_triple(): void
    {
        [$bagmati, $kathmandu, $ktmMetro] = $this->seedTree();
        $cat = ProfessionalCategory::factory()->create();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $res = $this->postJson('/api/v1/professionals/apply', [
            'professional_category_id' => $cat->id,
            'full_name' => 'Test User',
            'email' => 'loc@example.com',
            'license_number' => 'LIC-LOC',
            'province_id' => $bagmati->id,
            'district_id' => $kathmandu->id,
            'local_level_id' => $ktmMetro->id,
        ])->assertCreated();

        $res->assertJsonPath('data.location.province_id', $bagmati->id)
            ->assertJsonPath('data.location.district_id', $kathmandu->id)
            ->assertJsonPath('data.location.local_level_id', $ktmMetro->id)
            ->assertJsonPath('data.location.province.id', $bagmati->id)
            ->assertJsonPath('data.location.province.name_en', 'Bagmati')
            ->assertJsonPath('data.location.district.id', $kathmandu->id)
            ->assertJsonPath('data.location.local_level.id', $ktmMetro->id);

        $this->assertDatabaseHas('professionals', [
            'email' => 'loc@example.com',
            'province_id' => $bagmati->id,
            'district_id' => $kathmandu->id,
            'local_level_id' => $ktmMetro->id,
        ]);
    }

    public function test_apply_allows_optional_local_level_to_be_omitted(): void
    {
        [$bagmati, $kathmandu] = $this->seedTree();
        $cat = ProfessionalCategory::factory()->create();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $res = $this->postJson('/api/v1/professionals/apply', [
            'professional_category_id' => $cat->id,
            'full_name' => 'No Local Level',
            'email' => 'nolocal@example.com',
            'license_number' => 'LIC-NL',
            'province_id' => $bagmati->id,
            'district_id' => $kathmandu->id,
        ])->assertCreated();

        $res->assertJsonPath('data.location.local_level', null)
            ->assertJsonPath('data.location.local_level_id', null)
            ->assertJsonPath('data.location.district.id', $kathmandu->id);
        $this->assertDatabaseHas('professionals', [
            'email' => 'nolocal@example.com',
            'province_id' => $bagmati->id,
            'district_id' => $kathmandu->id,
            'local_level_id' => null,
        ]);
    }

    public function test_apply_requires_province_and_district(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/professionals/apply', [
            'professional_category_id' => $cat->id,
            'full_name' => 'Missing Location',
            'email' => 'missing@example.com',
            'license_number' => 'LIC-MISS',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION');
    }

    public function test_apply_rejects_district_outside_province(): void
    {
        [$bagmati, , , , $kaski] = $this->seedTree();
        $cat = ProfessionalCategory::factory()->create();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Kaski belongs to Gandaki, not Bagmati → integrity failure (422).
        $res = $this->postJson('/api/v1/professionals/apply', [
            'professional_category_id' => $cat->id,
            'full_name' => 'Mismatch',
            'email' => 'mismatch@example.com',
            'license_number' => 'LIC-MM',
            'province_id' => $bagmati->id,
            'district_id' => $kaski->id,
        ])->assertStatus(422);

        $res->assertJsonPath('error.code', 'VALIDATION');
        $this->assertArrayHasKey('district_id', $res->json('error.details'));
    }

    public function test_patch_me_updates_location(): void
    {
        [$bagmati, $kathmandu, $ktmMetro] = $this->seedTree();
        $cat = ProfessionalCategory::factory()->create();
        $user = User::factory()->create();
        $pro = Professional::factory()->create([
            'user_id' => $user->id,
            'professional_category_id' => $cat->id,
            'status' => Professional::STATUS_PENDING,
            'province_id' => $bagmati->id,
            'district_id' => $kathmandu->id,
        ]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/professionals/me', [
            'local_level_id' => $ktmMetro->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.location.local_level.id', $ktmMetro->id);

        $this->assertDatabaseHas('professionals', [
            'id' => $pro->id,
            'local_level_id' => $ktmMetro->id,
        ]);
    }
}
