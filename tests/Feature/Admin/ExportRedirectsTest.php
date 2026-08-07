<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Accounting\ReportPage as AccountingReportPage;
use App\Livewire\Admin\Accounting\TransactionTable;
use App\Livewire\Admin\Certificates\CertificateGenerator;
use App\Livewire\Admin\IdCards\IdCardGenerator;
use App\Livewire\Admin\Membership\MemberTable;
use App\Livewire\Admin\Membership\RegisteredUserTable;
use App\Livewire\Admin\Reports\FinancialReport;
use App\Livewire\Admin\Reports\MembershipReport;
use App\Models\AdminUser;
use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Permission;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * OOM FIX — the CSV/XLSX/ZIP export actions must REDIRECT to a streaming GET
 * controller, never RETURN a StreamedResponse/BinaryFileResponse from the Livewire
 * action. Livewire 3's SupportFileDownloads base64-buffers any file response an
 * action returns into the AJAX payload → OOM on large tenants. A redirect's effect
 * payload is a tiny URL string, so proving the action redirects (rather than
 * emitting a file) is the regression guard.
 *
 * @group merge-gate
 */
class ExportRedirectsTest extends TestCase
{
    use RefreshTwoDatabases;

    private function admin(array $abilities = []): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        foreach ($abilities as $ability) {
            $perm = Permission::query()->firstOrCreate(
                ['name' => $ability],
                ['display_name' => $ability, 'group' => 'exports'],
            );
            $admin->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return $admin;
    }

    public function test_id_card_bulk_download_zip_redirects_to_the_streaming_controller(): void
    {
        Storage::fake('private');

        $admin = $this->admin(['id_cards.generate']);
        $template = IdCardTemplate::factory()->create(['is_default' => true]);

        $file = File::query()->create([
            'disk' => 'private',
            'path' => 'id-cards/issues/1/'.Str::lower(Str::random(8)).'-front.png',
            'original_name' => 'front.png',
            'mime_type' => 'image/png',
            'size' => 10,
            'scope' => 'private',
            'collection' => 'id_card_issue_front',
        ]);

        $issue = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'file_id' => $file->id,
            'issued_at' => now(),
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardGenerator::class)
            ->set('selectedIssueIds', [$issue->id])
            ->call('bulkDownloadZip')
            ->assertRedirect(route('admin.id-cards.bulk-download', ['ids' => [$issue->id]]));
    }

    public function test_certificate_bulk_download_zip_redirects_to_the_streaming_controller(): void
    {
        Storage::fake('private');

        $admin = $this->admin(['certificates.generate']);
        $template = CertificateTemplate::factory()->create(['is_default' => true]);

        $file = File::query()->create([
            'disk' => 'private',
            'path' => 'certificates/issues/1/'.Str::lower(Str::random(8)).'.png',
            'original_name' => 'cert.png',
            'mime_type' => 'image/png',
            'size' => 10,
            'scope' => 'private',
            'collection' => 'certificate_issue',
        ]);

        $issue = CertificateIssue::factory()->create([
            'template_id' => $template->id,
            'render_status' => 'ready',
            'file_id' => $file->id,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(CertificateGenerator::class)
            ->set('selectedIssueIds', [$issue->id])
            ->call('bulkDownloadZip')
            ->assertRedirect(route('admin.certificates.bulk-download', ['ids' => [$issue->id]]));
    }

    public function test_member_roster_export_redirects_to_the_streaming_controller(): void
    {
        $admin = $this->admin(['membership.members.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(MemberTable::class)
            ->set('search', 'alice')
            ->set('status', 'active')
            ->set('accountStatus', 'active')
            ->call('export')
            ->assertRedirect(route('admin.membership.export.members', [
                'search' => 'alice',
                'status' => 'active',
                'membership_type' => null,
                'expiring_in' => null,
                'account_status' => 'active',
            ]));
    }

    public function test_registered_users_export_redirects(): void
    {
        $admin = $this->admin(['membership.members.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(RegisteredUserTable::class)
            ->call('export')
            ->assertRedirect();
    }

    public function test_membership_report_csv_and_xlsx_exports_redirect(): void
    {
        $admin = $this->admin(['reports.membership.view', 'reports.membership.export']);

        Livewire::actingAs($admin, 'admin')
            ->test(MembershipReport::class)
            ->call('exportCsv')
            ->assertRedirect();

        Livewire::actingAs($admin, 'admin')
            ->test(MembershipReport::class)
            ->call('exportXlsx')
            ->assertRedirect();
    }

    public function test_financial_report_csv_export_redirects(): void
    {
        $admin = $this->admin(['reports.financial.view', 'reports.financial.export']);

        Livewire::actingAs($admin, 'admin')
            ->test(FinancialReport::class)
            ->call('exportCsv')
            ->assertRedirect();
    }

    public function test_accounting_transactions_export_redirects(): void
    {
        $admin = $this->admin(['accounting.view', 'accounting.export']);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionTable::class)
            ->call('exportCsv')
            ->assertRedirect();
    }

    public function test_accounting_report_export_redirects(): void
    {
        $admin = $this->admin(['accounting.view_reports', 'accounting.export']);

        Livewire::actingAs($admin, 'admin')
            ->test(AccountingReportPage::class)
            ->call('exportCsv')
            ->assertRedirect();
    }
}
