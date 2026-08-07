<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_table_lists_and_filters_by_status(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        Professional::factory()->approved()->create([
            'professional_category_id' => $cat->id,
            'full_name' => 'Approved One',
        ]);
        Professional::factory()->create([
            'professional_category_id' => $cat->id,
            'full_name' => 'Pending One',
        ]);

        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->firstOrCreate(
            ['name' => 'professionals.view'],
            ['display_name' => 'View professionals', 'group' => 'professionals'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.professionals.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Pending One')
            ->assertDontSee('Approved One');
    }
}
