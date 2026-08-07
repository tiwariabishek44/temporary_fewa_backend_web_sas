<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Medicines\QuickAddMedicine;
use App\Models\AdminUser;
use App\Models\Company;
use App\Models\Medicine;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Quick-add medicine modal: collects only name + company, creates a draft
 * (is_active=false, other fields null) and redirects to the detail/edit page.
 * Supports inline company creation.
 */
class QuickAddMedicineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_quick_create_makes_a_draft_with_only_name_and_company(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);
        $company = Company::factory()->create();

        Livewire::test(QuickAddMedicine::class)
            ->set('name', 'Paracetamol 500')
            ->set('companyId', $company->id)
            ->call('save');

        $med = Medicine::query()->where('name', 'Paracetamol 500')->firstOrFail();

        $this->assertSame($company->id, $med->company_id);
        $this->assertFalse($med->is_active);
        $this->assertNull($med->strength);
        $this->assertNull($med->generic_id);
        // form_id / pack_size_id retired 2026-07-14 into medicine_prices; a
        // quick-add draft has no prices at all, and must be status=draft so
        // scopePublished() keeps it off the public site and out of the API.
        $this->assertSame(0, $med->prices()->count());
        $this->assertSame(\App\Models\Medicine::STATUS_DRAFT, $med->status);
        $this->assertFalse($med->isComplete());
    }

    public function test_save_redirects_to_the_medicine_edit_page(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);
        $company = Company::factory()->create();

        Livewire::test(QuickAddMedicine::class)
            ->set('name', 'Redirectol')
            ->set('companyId', $company->id)
            ->call('save')
            ->assertRedirect(route('admin.medicines.medicines.edit', Medicine::query()->where('name', 'Redirectol')->value('id')));
    }

    public function test_name_is_required(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);
        $company = Company::factory()->create();

        Livewire::test(QuickAddMedicine::class)
            ->set('name', '')
            ->set('companyId', $company->id)
            ->call('save')
            ->assertHasErrors(['name' => 'required']);

        $this->assertSame(0, Medicine::query()->count());
    }

    public function test_company_is_required(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(QuickAddMedicine::class)
            ->set('name', 'Orphanol')
            ->set('companyId', null)
            ->call('save')
            ->assertHasErrors(['companyId' => 'required']);

        $this->assertSame(0, Medicine::query()->count());
    }

    public function test_inline_company_create_makes_a_company_and_selects_it(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $component = Livewire::test(QuickAddMedicine::class)
            ->set('newCompanyName', 'Fresh Pharma Ltd')
            ->call('createCompany');

        $company = Company::query()->where('name', 'Fresh Pharma Ltd')->firstOrFail();

        $this->assertTrue($company->is_active);
        $component->assertSet('companyId', $company->id);
        // Inline-add UI collapses after creating.
        $component->assertSet('showNewCompany', false);
    }

    public function test_inline_company_create_then_save_creates_draft_for_new_company(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(QuickAddMedicine::class)
            ->set('name', 'Brandnew Tab')
            ->set('newCompanyName', 'Brandnew Pharma')
            ->call('createCompany')
            ->call('save');

        $company = Company::query()->where('name', 'Brandnew Pharma')->firstOrFail();
        $med = Medicine::query()->where('name', 'Brandnew Tab')->firstOrFail();

        $this->assertSame($company->id, $med->company_id);
        $this->assertFalse($med->is_active);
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
