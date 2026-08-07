<?php

namespace Tests\Feature\Admin\Reports;

use App\Livewire\Admin\Reports\FinancialReport;
use App\Models\AdminUser;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Permission;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class FinancialReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_resolves_to_financial_report_component(): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/admin/reports/financial', 'GET'));

        $this->assertSame('admin.reports.financial', $route->getName());
        $action = $route->getAction()['uses'] ?? null;
        $this->assertNotNull($action);
        $this->assertTrue(str_starts_with($action, FinancialReport::class));
    }

    public function test_financial_report_renders_metrics_and_filters(): void
    {
        $admin = $this->actingAsAdminWithPermissions(['reports.financial.view', 'reports.financial.export']);

        $membershipType = MembershipType::factory()->create();
        $member = Member::factory()->create([
            'membership_type_id' => $membershipType->id,
            'member_code' => 'MT0001',
        ]);

        $membershipRequest = MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $membershipType->id,
        ]);

        $paymentMethod = PaymentMethod::query()->create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual Slip',
            'name_ne' => 'म्यानुअल स्लिप',
            'instructions_en' => 'Upload bank slip',
            'instructions_ne' => 'ब्याक स्लिप अपलोड गर्नुहोस्',
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        $invoice = Invoice::query()->create([
            'membership_request_id' => $membershipRequest->id,
            'member_id' => $member->id,
            'payment_method_id' => $paymentMethod->id,
            'amount_npr' => 1500,
            'status' => Invoice::STATUS_PAID,
            'invoice_type' => 'initial',
            'issued_at' => now()->subDays(5),
            'paid_at' => now()->subDays(2),
            'reference_no' => 'INV-'.Str::upper(Str::random(6)),
        ]);

        Payment::query()->create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $paymentMethod->id,
            'method' => 'manual_slip',
            'source' => 'manual_slip',
            'amount_npr' => 1500,
            'status' => Payment::STATUS_SUCCEEDED,
            'review_channel' => 'manual',
            'txn_ref' => 'TXN-12345',
            'slip_path' => null,
            'submitted_by' => $member->user_id,
            'submitted_at' => now()->subDays(3),
            'reviewed_by' => $admin->id,
            'reviewed_at' => now()->subDay(),
            'review_notes' => 'Approved',
        ]);

        $component = Livewire::test(FinancialReport::class)
            ->assertSee($invoice->reference_no)
            ->assertSee('Manual Slip');

        $metrics = $component->viewData('metrics');
        $this->assertEquals(1500.0, (float) $metrics['total_all_time']);
        $this->assertGreaterThanOrEqual(1500.0, (float) $metrics['total_this_year']);

        $component
            ->set('status', Payment::STATUS_SUCCEEDED)
            ->assertSee($invoice->reference_no);

        $component->call('exportCsv')
            ->assertFileDownloaded(fn (string $name) => str_contains($name, 'financial-transactions'));

        $component->call('exportXlsx')
            ->assertFileDownloaded(fn (string $name) => str_contains($name, 'financial-transactions') && str_ends_with($name, '.xlsx'));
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
                    'group' => 'reports',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
