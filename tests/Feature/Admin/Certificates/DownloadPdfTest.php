<?php

namespace Tests\Feature\Admin\Certificates;

use App\Models\AdminUser;
use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\File;
use App\Models\Permission;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class DownloadPdfTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        // Bypass tenancy middleware so plain HTTP controller routes resolve in
        // isolation (same pattern as ReportExportTest and DashboardPageTest).
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_admin_can_download_ready_certificate_pdf(): void
    {
        Storage::fake('private');
        Storage::disk('private')->put('certificates/issues/1/test.pdf', '%PDF-1.4 stub');

        /** @var CertificateTemplate $template */
        $template = CertificateTemplate::factory()->create();
        /** @var File $pdf */
        $pdf = File::factory()->create([
            'disk' => 'private',
            'path' => 'certificates/issues/1/test.pdf',
            'original_name' => 'test.pdf',
            'mime_type' => 'application/pdf',
            'size' => 13,
            'scope' => 'private',
            'collection' => 'certificate_issue_pdf',
        ]);
        /** @var CertificateIssue $issue */
        $issue = CertificateIssue::factory()->for($template, 'template')->create([
            'render_status' => 'ready',
            'pdf_file_id' => (int) $pdf->getKey(),
        ]);

        $this->actingAsAdminWithPermissions(['certificates.generate']);

        $response = $this->get(route('admin.certificates.download-pdf', $issue));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_pdf_route_404s_when_issue_not_ready(): void
    {
        $issue = CertificateIssue::factory()->create(['render_status' => 'pending']);

        $this->actingAsAdminWithPermissions(['certificates.generate']);

        $this->get(route('admin.certificates.download-pdf', $issue))
            ->assertNotFound();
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
                    'group' => 'certificates',
                ],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
