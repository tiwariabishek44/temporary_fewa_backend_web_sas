<?php

namespace Tests\Feature\Admin\Adr;

use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\AppSetting;
use App\Models\Permission;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The export route is a plain HTTP controller; bypass tenancy middleware
        // the same way the API tests do so routing resolves in isolation.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Enable the adr_reporting module so module:adr_reporting gate passes.
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    public function test_export_route_returns_csv_for_admins_with_export_permission(): void
    {
        AdrReport::factory()->count(2)->create(['drug_name' => 'TestDrug']);

        $this->actingAsAdminWithPermissions(['adr.reports.export']);

        $response = $this->get('/admin/adr/reports/export/download');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('TestDrug', $response->streamedContent());
    }

    public function test_export_includes_csv_header_row(): void
    {
        $this->actingAsAdminWithPermissions(['adr.reports.export']);

        $response = $this->get('/admin/adr/reports/export/download');

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('Tracking ID', $content);
        $this->assertStringContainsString('Drug Name', $content);
        $this->assertStringContainsString('Seriousness', $content);
    }

    public function test_export_with_empty_results_returns_header_only_csv(): void
    {
        $this->actingAsAdminWithPermissions(['adr.reports.export']);

        $response = $this->get('/admin/adr/reports/export/download');

        $response->assertOk();
        $content = $response->streamedContent();
        // Should have exactly one line (header) when no reports exist.
        $lines = array_filter(explode("\n", trim($content)));
        $this->assertCount(1, $lines, 'Expected only header row for empty export.');
    }

    public function test_status_filter_applied_to_export(): void
    {
        AdrReport::factory()->create(['drug_name' => 'DrugA', 'status' => 'submitted']);
        AdrReport::factory()->reviewed()->create(['drug_name' => 'DrugB']);

        $this->actingAsAdminWithPermissions(['adr.reports.export']);

        $content = $this->get('/admin/adr/reports/export/download?statusFilter=reviewed')
            ->streamedContent();

        $this->assertStringContainsString('DrugB', $content);
        $this->assertStringNotContainsString('DrugA', $content);
    }

    public function test_admin_without_export_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $this->get('/admin/adr/reports/export/download')
            ->assertForbidden();
    }

    public function test_unauthenticated_user_is_redirected(): void
    {
        $this->get('/admin/adr/reports/export/download')
            ->assertRedirect();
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
