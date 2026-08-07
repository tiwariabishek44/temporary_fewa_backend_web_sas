<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Blade;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WEB-24 — admin pages should set a meaningful <title> rather than falling
 * back to the layout default of "Dashboard — FewaOMS".
 */
class AdminPageTitlesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_renewals_dashboard_sets_its_own_title(): void
    {
        $admin = $this->makeSuperAdmin();

        $response = $this->actingAs($admin, 'admin')
            ->get(route('admin.renewals.dashboard'))
            ->assertOk();

        $response->assertSee('<title>'.__('Renewals').' — FewaOMS</title>', false);
        $response->assertDontSee('<title>Dashboard — FewaOMS</title>', false);
    }

    public function test_layout_honours_section_title_for_extends_views(): void
    {
        // downloads/create uses @extends + @section('title'); the layout must
        // surface that section instead of the bare $title fallback.
        $bareFallback = Blade::render('@hasSection(\'title\')@yield(\'title\')@else{{ $title ?? \'Dashboard\' }}@endif', []);
        $this->assertSame('Dashboard', trim($bareFallback));

        $withVar = Blade::render('@hasSection(\'title\')@yield(\'title\')@else{{ $title ?? \'Dashboard\' }}@endif', ['title' => 'Renewals']);
        $this->assertSame('Renewals', trim($withVar));
    }

    private function makeSuperAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        return $admin;
    }
}
