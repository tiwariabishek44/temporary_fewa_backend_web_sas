<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminCreateRoutesTest extends TestCase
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

    public function test_news_create_route_renders(): void
    {
        $admin = $this->makeSuperAdmin();

        // admin.cms.news.index is a backward-compat redirect to admin.news.index
        $this->actingAs($admin, 'admin')
            ->get(route('admin.cms.news.index'))
            ->assertRedirect();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.cms.news.create'))
            ->assertOk();
    }

    public function test_notice_create_route_renders(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.cms.notices.create'))
            ->assertOk();
    }

    public function test_news_category_create_route_renders(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.cms.news.categories.create'))
            ->assertOk();
    }

    public function test_payment_method_create_route_renders(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.payments.methods.create'))
            ->assertOk();
    }

    public function test_media_album_create_route_renders(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.media.albums.create'))
            ->assertOk();
    }

    private function makeSuperAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create([
            'is_active' => true,
        ]);

        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        return $admin;
    }
}
