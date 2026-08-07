<?php

namespace Tests\Feature\PriceList\Admin;

use App\Http\Middleware\CheckModuleEnabled;
use App\Models\AdminUser;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * HTTP smoke tests for the price list admin surface.
 *
 * Catches what Livewire::test() misses: layout-500, dead ->can() buttons,
 * mount-param 404, and model-prop/route-param TypeErrors.
 * Per livewire_fullpage_testing_gap: Livewire::test() renders only the
 * fragment; full-page HTTP GET catches layout failures and mount-param issues.
 */
class PriceListAdminSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            CheckModuleEnabled::class,
        ]);

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_price_list_index_renders_200(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.price-list.index'))
            ->assertOk();
    }

    public function test_price_list_categories_renders_200(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.price-list.categories'))
            ->assertOk();
    }

    private function makeSuperAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role  = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        return $admin;
    }
}
