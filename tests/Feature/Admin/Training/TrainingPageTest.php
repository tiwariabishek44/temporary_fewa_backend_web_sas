<?php

namespace Tests\Feature\Admin\Training;

use App\Livewire\Admin\Training\TrainingPage;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * TrainingPage tabbed host — merges the formerly separate "Programs" and
 * "Categories" admin pages into one tabbed view (programs | categories).
 */
class TrainingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_default_tab_is_programs(): void
    {
        $this->actingAsAdminWithPermissions(['training.manage']);

        Livewire::test(TrainingPage::class)->assertSet('tab', 'programs');
    }

    public function test_switch_tab_to_categories(): void
    {
        $this->actingAsAdminWithPermissions(['training.manage']);

        Livewire::test(TrainingPage::class)
            ->call('switchTab', 'categories')
            ->assertSet('tab', 'categories');
    }

    public function test_invalid_tab_is_ignored(): void
    {
        $this->actingAsAdminWithPermissions(['training.manage']);

        Livewire::test(TrainingPage::class)
            ->call('switchTab', 'nonexistent')
            ->assertSet('tab', 'programs');
    }

    public function test_programs_tab_renders_training_table_child(): void
    {
        $this->actingAsAdminWithPermissions(['training.manage']);

        Livewire::test(TrainingPage::class)
            ->assertSet('tab', 'programs')
            ->assertSeeHtml('training-programs');
    }

    public function test_categories_tab_renders_category_table_child(): void
    {
        $this->actingAsAdminWithPermissions(['training.manage']);

        Livewire::test(TrainingPage::class, ['tab' => 'categories'])
            ->assertSet('tab', 'categories')
            ->assertSeeHtml('training-categories');
    }

    public function test_admin_without_manage_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        try {
            (new TrainingPage)->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'training',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
