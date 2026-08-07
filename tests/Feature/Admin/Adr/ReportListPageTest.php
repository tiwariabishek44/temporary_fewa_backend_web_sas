<?php

namespace Tests\Feature\Admin\Adr;

use App\Livewire\Admin\Adr\ReportListPage;
use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\Permission;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ReportListPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_with_view_permission_sees_reports(): void
    {
        AdrReport::factory()->count(3)->create();

        $this->actingAsAdminWithPermissions(['adr.reports.view']);

        Livewire::test(ReportListPage::class)
            ->assertViewHas('reports', fn ($p) => $p->total() === 3)
            ->assertSeeText('Submitted');
    }

    public function test_reports_contain_tracking_id_prefix(): void
    {
        AdrReport::factory()->create(['tracking_id' => 'ADR-2026-000001']);

        $this->actingAsAdminWithPermissions(['adr.reports.view']);

        Livewire::test(ReportListPage::class)
            ->assertSeeText('ADR-2026-000001');
    }

    public function test_status_filter_narrows_results(): void
    {
        AdrReport::factory()->count(2)->create(['status' => 'submitted']);
        AdrReport::factory()->count(3)->reviewed()->create();

        $this->actingAsAdminWithPermissions(['adr.reports.view']);

        Livewire::test(ReportListPage::class)
            ->set('statusFilter', 'reviewed')
            ->assertViewHas('reports', fn ($p) => $p->total() === 3);
    }

    public function test_seriousness_filter_narrows_results(): void
    {
        AdrReport::factory()->count(2)->create(['seriousness' => 'serious']);
        AdrReport::factory()->count(4)->create(['seriousness' => 'non_serious']);

        $this->actingAsAdminWithPermissions(['adr.reports.view']);

        Livewire::test(ReportListPage::class)
            ->set('seriousnessFilter', 'serious')
            ->assertViewHas('reports', fn ($p) => $p->total() === 2);
    }

    public function test_search_filters_by_drug_name(): void
    {
        AdrReport::factory()->create(['drug_name' => 'Paracetamol']);
        AdrReport::factory()->create(['drug_name' => 'Ibuprofen']);

        $this->actingAsAdminWithPermissions(['adr.reports.view']);

        Livewire::test(ReportListPage::class)
            ->set('search', 'Paracetamol')
            ->assertViewHas('reports', fn ($p) => $p->total() === 1);
    }

    public function test_admin_without_permission_is_forbidden(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $thrown = null;
        try {
            Livewire::withoutLazyLoading()->test(ReportListPage::class);
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        if ($thrown === null) {
            $component = new ReportListPage();
            try {
                $component->mount();
                $this->fail('Expected mount() to abort with 403.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
                return;
            }
        }

        $this->assertTrue(
            $thrown instanceof HttpException && $thrown->getStatusCode() === 403,
            'Expected 403 HttpException, got '.get_class($thrown).': '.$thrown->getMessage()
        );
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
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'adr',
                ],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
