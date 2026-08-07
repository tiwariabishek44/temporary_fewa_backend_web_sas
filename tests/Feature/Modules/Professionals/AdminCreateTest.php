<?php

namespace Tests\Feature\Modules\Professionals;

use App\Livewire\Admin\Professionals\ProfessionalCreate;
use App\Models\AdminUser;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Permission;
use App\Models\ProfessionalCategory;
use App\Models\Province;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminCreateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
        session()->start();
    }

    private function admin(): AdminUser
    {
        $perm = Permission::firstOrCreate(
            ['name' => 'professionals.manage'],
            ['display_name' => 'Manage professionals', 'group' => 'professionals'],
        );
        $admin = AdminUser::factory()->create();
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        return $admin;
    }

    public function test_admin_can_create_professional(): void
    {
        $cat = ProfessionalCategory::factory()->create(['name_en' => 'Pharmacist']);
        $province = Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'code' => 'KTM', 'is_active' => true]);

        Livewire::actingAs($this->admin(), 'admin')
            ->test(ProfessionalCreate::class)
            ->set('professional_category_id', $cat->id)
            ->set('full_name', 'Bina Tamang')
            ->set('email', 'bina@example.com')
            ->set('license_number', 'LIC-501')
            ->set('provinceId', $province->id)
            ->set('districtId', $district->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.professionals.index'));

        $this->assertDatabaseHas('professionals', [
            'full_name' => 'Bina Tamang',
            'email' => 'bina@example.com',
            'license_number' => 'LIC-501',
            'province_id' => $province->id,
            'district_id' => $district->id,
        ]);
    }

    public function test_create_requires_province_and_district(): void
    {
        $cat = ProfessionalCategory::factory()->create();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(ProfessionalCreate::class)
            ->set('professional_category_id', $cat->id)
            ->set('full_name', 'No Location')
            ->set('email', 'noloc@example.com')
            ->set('license_number', 'LIC-NL')
            ->call('save')
            ->assertHasErrors(['provinceId', 'districtId']);
    }

    public function test_selecting_province_filters_districts_in_cascade(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        $bagmati = Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $gandaki = Province::create(['name_en' => 'Gandaki', 'name_ne' => 'गण्डकी', 'is_active' => true]);
        $kathmandu = District::create(['province_id' => $bagmati->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'code' => 'KTM', 'is_active' => true]);
        $kaski = District::create(['province_id' => $gandaki->id, 'name_en' => 'Kaski', 'name_ne' => 'कास्की', 'code' => 'KSK', 'is_active' => true]);
        $ktmMetro = LocalLevel::create(['district_id' => $kathmandu->id, 'name_en' => 'Kathmandu Metropolitan', 'name_ne' => 'काठमाडौं महानगर', 'type' => 'metropolitan', 'is_active' => true]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(ProfessionalCreate::class)
            ->set('provinceId', $bagmati->id);

        // Only Bagmati's districts appear once a province is selected.
        $districtIds = collect($component->viewData('districts'))->pluck('id')->all();
        $this->assertContains($kathmandu->id, $districtIds);
        $this->assertNotContains($kaski->id, $districtIds);

        // Selecting a district unlocks its local levels.
        $component->set('districtId', $kathmandu->id);
        $localLevelIds = collect($component->viewData('localLevels'))->pluck('id')->all();
        $this->assertContains($ktmMetro->id, $localLevelIds);

        // Changing province resets the dependent selections.
        $component->set('provinceId', $gandaki->id);
        $this->assertNull($component->get('districtId'));
        $this->assertNull($component->get('localLevelId'));
    }

    public function test_local_level_search_filters_within_district(): void
    {
        $bagmati = Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $kathmandu = District::create(['province_id' => $bagmati->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'code' => 'KTM', 'is_active' => true]);
        $metro = LocalLevel::create(['district_id' => $kathmandu->id, 'name_en' => 'Kathmandu Metropolitan', 'name_ne' => 'काठमाडौं महानगर', 'type' => 'metropolitan', 'is_active' => true]);
        $budha = LocalLevel::create(['district_id' => $kathmandu->id, 'name_en' => 'Budhanilkantha', 'name_ne' => 'बुढानिलकण्ठ', 'type' => 'municipality', 'is_active' => true]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(ProfessionalCreate::class)
            ->set('provinceId', $bagmati->id)
            ->set('districtId', $kathmandu->id)
            ->set('localLevelSearch', 'Budha');

        $ids = collect($component->viewData('localLevels'))->pluck('id')->all();
        $this->assertContains($budha->id, $ids);
        $this->assertNotContains($metro->id, $ids);
    }
}
