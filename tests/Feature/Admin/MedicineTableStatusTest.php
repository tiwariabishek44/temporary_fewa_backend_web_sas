<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Medicines\Landing;
use App\Livewire\Admin\Medicines\MedicineTable;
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
 * Medicines list shows an "Incomplete" badge for drafts, and the table no
 * longer carries its own duplicate "New Medicine" button. The Overview
 * (landing) no longer renders a duplicate sub-nav.
 */
class MedicineTableStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_draft_row_shows_incomplete_badge(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create();
        Medicine::query()->create([
            'name' => 'Draftol',
            'slug' => 'draftol',
            'company_id' => $company->id,
            'is_active' => false,
        ]);

        Livewire::test(MedicineTable::class)
            ->assertSee(__('medicines.status_incomplete'));
    }

    public function test_complete_active_row_shows_active_badge(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Medicine::factory()->create(['name' => 'Calpol', 'is_active' => true]);

        Livewire::test(MedicineTable::class)
            ->assertSee(__('medicines.status_active'))
            ->assertDontSee(__('medicines.status_incomplete'));
    }

    public function test_table_does_not_render_its_own_new_medicine_button(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(MedicineTable::class)
            ->assertDontSeeHtml(route('admin.medicines.medicines.create'));
    }

    public function test_landing_does_not_render_duplicate_sub_nav(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // The duplicate sub-nav linked to systemics + import; those links only
        // ever lived in that nav. The stat-card "view all" links to generics /
        // companies index are legitimately kept, so we don't assert on those.
        //
        // The import URL is asserted as a LITERAL, not via route(): Wave 1B
        // deleted the CSV import feature outright, so there is no longer any
        // route name to generate it from. The landing must not advertise the
        // dead URL.
        Livewire::test(Landing::class)
            ->assertDontSeeHtml(route('admin.medicines.systemics.index'))
            ->assertDontSeeHtml('/admin/medicines/import')
            ->assertDontSeeHtml('<nav');
    }

    public function test_landing_recent_table_shows_incomplete_badge_for_a_draft(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create();
        Medicine::query()->create([
            'name' => 'Recentol',
            'slug' => 'recentol',
            'company_id' => $company->id,
            'is_active' => false,
        ]);

        // Admin overview intentionally lists drafts so admins can finish them;
        // a blank-strength draft must read as "Incomplete", not broken.
        Livewire::test(Landing::class)
            ->assertSee('Recentol')
            ->assertSee(__('medicines.status_incomplete'));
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
