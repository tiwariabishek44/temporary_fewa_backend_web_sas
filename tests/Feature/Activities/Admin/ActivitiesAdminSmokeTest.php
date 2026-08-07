<?php

namespace Tests\Feature\Activities\Admin;

use App\Http\Middleware\CheckModuleEnabled;
use App\Models\Activity;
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
 * Task 9 — HTTP smoke tests for the activities admin surface.
 *
 * Catches what Livewire::test() misses: layout-500, dead ->can() buttons,
 * mount-param 404, and model-prop/route-param TypeErrors.
 * Per livewire_fullpage_testing_gap: Livewire::test() renders only the
 * fragment; full-page HTTP GET catches layout failures and mount-param issues.
 */
class ActivitiesAdminSmokeTest extends TestCase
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

    public function test_activities_index_renders_200(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.activities.index'))
            ->assertOk();
    }

    public function test_activities_create_renders_200(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.activities.create'))
            ->assertOk();
    }

    public function test_activities_edit_renders_200(): void
    {
        $admin = $this->makeSuperAdmin();

        $activity = Activity::create([
            'title_en' => 'Test Activity',
            'slug' => 'test-activity',
            'is_published' => false,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.activities.edit', ['activityId' => $activity->id]))
            ->assertOk();
    }

    public function test_activities_categories_renders_200(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.activities.categories'))
            ->assertOk();
    }

    private function makeSuperAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        return $admin;
    }
}
