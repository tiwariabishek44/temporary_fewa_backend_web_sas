<?php

namespace Tests\Feature\Admin\Recall;

use App\Livewire\Admin\Recall\RecallPage;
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
 * RecallPage tabbed host — merges the formerly separate "Recall Notices" and
 * "Recall Reports" admin pages into one tabbed view (notices | reports),
 * mirroring the ProfessionalsPage pattern.
 */
class RecallPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_default_tab_is_notices(): void
    {
        $this->actingAsAdminWithPermissions(['recall.notices.view']);

        Livewire::test(RecallPage::class)->assertSet('tab', 'notices');
    }

    public function test_switch_tab_to_reports(): void
    {
        $this->actingAsAdminWithPermissions(['recall.notices.view', 'recall.reports.view']);

        Livewire::test(RecallPage::class)
            ->call('switchTab', 'reports')
            ->assertSet('tab', 'reports');
    }

    public function test_invalid_tab_is_ignored(): void
    {
        $this->actingAsAdminWithPermissions(['recall.notices.view']);

        Livewire::test(RecallPage::class)
            ->call('switchTab', 'nonexistent')
            ->assertSet('tab', 'notices');
    }

    public function test_notices_tab_renders_index_child(): void
    {
        $this->actingAsAdminWithPermissions(['recall.notices.view']);

        Livewire::test(RecallPage::class)
            ->assertSet('tab', 'notices')
            ->assertSeeHtml('recall-notices');
    }

    public function test_reports_tab_renders_reports_inbox_child(): void
    {
        $this->actingAsAdminWithPermissions(['recall.notices.view', 'recall.reports.view']);

        Livewire::test(RecallPage::class, ['tab' => 'reports'])
            ->assertSet('tab', 'reports')
            ->assertSeeHtml('recall-reports');
    }

    public function test_reports_only_admin_defaults_to_reports_tab(): void
    {
        $this->actingAsAdminWithPermissions(['recall.reports.view']);

        Livewire::test(RecallPage::class)->assertSet('tab', 'reports');
    }

    public function test_reports_tab_requires_reports_permission(): void
    {
        $this->actingAsAdminWithPermissions(['recall.notices.view']);

        Livewire::test(RecallPage::class)
            ->call('switchTab', 'reports')
            ->assertSet('tab', 'notices');
    }

    public function test_admin_without_any_recall_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        try {
            (new RecallPage)->mount();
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
                    'group' => 'recall',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
