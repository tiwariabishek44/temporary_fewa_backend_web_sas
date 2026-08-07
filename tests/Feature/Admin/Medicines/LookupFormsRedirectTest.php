<?php

namespace Tests\Feature\Admin\Medicines;

use App\Livewire\Admin\Medicines\CompanyForm;
use App\Livewire\Admin\Medicines\GenericForm;
use App\Livewire\Admin\Medicines\IndicationForm;
use App\Livewire\Admin\Medicines\SystemicForm;
use App\Livewire\Admin\Medicines\TherapeuticForm;
use App\Livewire\Admin\Medicines\UnitForm;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Systemic;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Each medicines lookup create/edit form must redirect to its list after a
 * successful save (previously they only toasted and stranded the admin).
 */
class LookupFormsRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_generic_save_redirects_to_generics_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // The bare admin.medicines.generics.index URL (/admin/medicines/generics)
        // is SHADOWED by the tabbed host GET /admin/medicines/{tab?}, which clamps
        // its sub-tab to the `about` overview — so it never reaches the list. The
        // redirect must carry the list sub-tab to actually land on GenericTable.
        // (GenericsViewAllRedirectTest proves the destination renders the list;
        // the other lookups in this file reach their lists via legacy aliasing or
        // standalone routes, so only generics needed the explicit sub-tab.)
        Livewire::test(GenericForm::class)
            ->set('name', 'Paracetamol')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.medicines.index', ['tab' => 'generics', 'subTab' => 'generics']));
    }

    public function test_company_save_redirects_to_companies_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(CompanyForm::class)
            ->set('name', 'Acme Pharma')
            ->set('country', 'NP')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.medicines.companies.index'));
    }

    public function test_systemic_save_redirects_to_systemics_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(SystemicForm::class)
            ->set('name', 'Cardiovascular')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.medicines.systemics.index'));
    }

    public function test_therapeutic_save_redirects_to_therapeutics_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $systemic = Systemic::factory()->create();

        Livewire::test(TherapeuticForm::class)
            ->set('name', 'Analgesics')
            ->set('systemic_id', $systemic->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.medicines.therapeutics.index'));
    }

    public function test_indication_save_redirects_to_indications_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(IndicationForm::class)
            ->set('name', 'Fever')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.medicines.indications.index'));
    }

    /**
     * `medicine_forms` + `pack_sizes` retired into `units` (Commercial track).
     * MedicineFormLookupForm and PackSizeForm are gone; UnitForm is their single
     * replacement and must keep the same redirect-after-save contract.
     */
    public function test_unit_save_redirects_to_units_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(UnitForm::class)
            ->set('name', 'Tablet')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.medicines.units.index'));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'medicines',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
