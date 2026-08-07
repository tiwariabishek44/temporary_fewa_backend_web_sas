<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Professionals\ProfessionalsPage;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Track A3.2 — ProfessionalsPage tabbed host component.
 *
 * Verifies tabs `professionals` and `categories`, permission gates, and that
 * the existing child components are mounted by key per tab.
 */
class ProfessionalsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_default_tab_is_professionals(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view']);

        Livewire::test(ProfessionalsPage::class)
            ->assertSet('tab', 'professionals');
    }

    public function test_switch_tab_to_categories(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        Livewire::test(ProfessionalsPage::class)
            ->call('switchTab', 'categories')
            ->assertSet('tab', 'categories');
    }

    public function test_invalid_tab_is_ignored(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view']);

        Livewire::test(ProfessionalsPage::class)
            ->call('switchTab', 'nonexistent')
            ->assertSet('tab', 'professionals');
    }

    public function test_professionals_tab_renders_professional_table_child(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view']);

        // Initial render — parent wire:snapshot contains children key-map.
        Livewire::test(ProfessionalsPage::class)
            ->assertSet('tab', 'professionals')
            ->assertSeeHtml('prof-professionals');
    }

    public function test_categories_tab_renders_professional_category_table_child(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        // Initial render with tab=categories so parent snapshot has the key.
        Livewire::test(ProfessionalsPage::class, ['tab' => 'categories'])
            ->assertSet('tab', 'categories')
            ->assertSeeHtml('prof-categories');
    }

    public function test_admin_without_any_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new ProfessionalsPage;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_categories_tab_requires_manage_permission(): void
    {
        // Admin with only view permission — cannot see categories tab.
        $this->actingAsAdminWithPermissions(['professionals.view']);

        Livewire::test(ProfessionalsPage::class)
            ->call('switchTab', 'categories')
            ->assertSet('tab', 'professionals');
    }

    public function test_mount_with_tab_query_param_initialises_correct_tab(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        Livewire::test(ProfessionalsPage::class, ['tab' => 'categories'])
            ->assertSet('tab', 'categories');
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
                    'group' => 'professionals',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
