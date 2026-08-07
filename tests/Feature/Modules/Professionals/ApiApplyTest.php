<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AppSetting;
use App\Models\District;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\Province;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApiApplyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
        AppSetting::query()->updateOrCreate(['key' => 'modules.professionals'], ['value_bool' => true]);
    }

    /** @return array{0: int, 1: int} province id, district id */
    private function seedLocation(): array
    {
        $province = Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'code' => 'KTM', 'is_active' => true]);

        return [$province->id, $district->id];
    }

    public function test_user_can_apply(): void
    {
        [$provinceId, $districtId] = $this->seedLocation();
        $cat = ProfessionalCategory::factory()->create();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/professionals/apply', [
            'professional_category_id' => $cat->id,
            'full_name' => 'Test User',
            'email' => 'test@example.com',
            'license_number' => 'LIC-X',
            'province_id' => $provinceId,
            'district_id' => $districtId,
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_second_apply_returns_409(): void
    {
        [$provinceId, $districtId] = $this->seedLocation();
        $cat = ProfessionalCategory::factory()->create();
        $user = User::factory()->create();
        Professional::factory()->create(['user_id' => $user->id, 'professional_category_id' => $cat->id]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/professionals/apply', [
            'professional_category_id' => $cat->id,
            'full_name' => 'Test User',
            'email' => 'test@example.com',
            'license_number' => 'LIC-Y',
            'province_id' => $provinceId,
            'district_id' => $districtId,
        ])
            ->assertStatus(409);
    }
}
