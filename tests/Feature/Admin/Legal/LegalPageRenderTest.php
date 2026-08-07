<?php

namespace Tests\Feature\Admin\Legal;

use App\Livewire\Admin\Legal\LegalPage;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WEB-02 regression: /admin/legal must render without a 500.
 *
 * The blade references route('admin.legal.documents.create'). If that named
 * route is not registered, Blade rendering fatals. Confirm both the route is
 * registered and the LegalPage component renders.
 */
class LegalPageRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_create_routes_are_registered(): void
    {
        $this->assertTrue(
            Route::has('admin.legal.documents.create'),
            'Route admin.legal.documents.create must be registered.'
        );
        $this->assertTrue(
            Route::has('admin.legal.categories.create'),
            'Route admin.legal.categories.create must be registered.'
        );
    }

    public function test_legal_page_renders_without_fatal(): void
    {
        // LegalPage (and the admin.legal.index route) gate on legal.view —
        // the read capability required to open the legal area.
        $this->actingAsAdminWithPermissions(['legal.view']);

        Livewire::test(LegalPage::class)
            ->assertOk()
            ->assertSet('tab', 'documents');
    }

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'legal',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
