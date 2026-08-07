<?php

namespace Tests\Feature\Admin\Reports;

use App\Livewire\Admin\Reports\MembershipReport;
use App\Models\AdminUser;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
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

class MembershipReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_resolves_to_membership_report_component(): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/admin/reports/membership', 'GET'));

        $this->assertSame('admin.reports.membership', $route->getName());
        $action = $route->getAction()['uses'] ?? null;
        $this->assertNotNull($action);
        $this->assertTrue(str_starts_with($action, MembershipReport::class));
    }

    public function test_membership_report_lists_members_and_supports_filters(): void
    {
        $admin = $this->actingAsAdminWithPermissions(['reports.membership.view', 'reports.membership.export']);

        $membershipType = MembershipType::factory()->create([
            'name_en' => 'Premium',
        ]);

        $memberWithPayments = Member::factory()->create([
            'membership_type_id' => $membershipType->id,
            'member_code' => 'PRM001',
        ]);

        $memberWithoutPayments = Member::factory()->create([
            'membership_type_id' => $membershipType->id,
            'member_code' => 'PRM002',
        ]);

        $previousTerm = Membership::factory()->create([
            'member_id' => $memberWithPayments->id,
            'membership_type_id' => $membershipType->id,
            'term_start' => now()->subYear(),
            'term_end' => now()->subMonths(4),
            'status' => 'expired',
        ]);

        Membership::factory()->create([
            'member_id' => $memberWithPayments->id,
            'membership_type_id' => $membershipType->id,
            'term_start' => now()->subMonths(3),
            'term_end' => now()->addMonths(9),
            'status' => 'active',
            'renewed_from_membership_id' => $previousTerm->id,
        ]);

        $membershipRequest = MembershipRequest::factory()->create([
            'user_id' => $memberWithPayments->user_id,
            'membership_type_id' => $membershipType->id,
        ]);

        $paymentMethod = PaymentMethod::query()->create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual Slip',
            'name_ne' => 'म्यानुअल स्लिप',
            'instructions_en' => 'Upload slip',
            'instructions_ne' => 'स्लिप अपलोड गर्नुहोस्',
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        $invoice = Invoice::query()->create([
            'membership_request_id' => $membershipRequest->id,
            'member_id' => $memberWithPayments->id,
            'payment_method_id' => $paymentMethod->id,
            'amount_npr' => 2500,
            'status' => Invoice::STATUS_PAID,
            'invoice_type' => 'renewal',
            'issued_at' => now()->subDays(10),
            'paid_at' => now()->subDays(5),
            'reference_no' => 'INV-'.Str::upper(Str::random(6)),
        ]);

        Payment::query()->create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $paymentMethod->id,
            'method' => 'manual_slip',
            'source' => 'manual_slip',
            'amount_npr' => 2500,
            'status' => Payment::STATUS_SUCCEEDED,
            'review_channel' => 'manual',
            'txn_ref' => 'REN-123',
            'submitted_by' => $memberWithPayments->user_id,
            'submitted_at' => now()->subDays(6),
            'reviewed_by' => $admin->id,
            'reviewed_at' => now()->subDays(5),
            'review_notes' => 'Approved',
        ]);

        $component = Livewire::test(MembershipReport::class)
            ->assertSee('PRM001')
            ->assertSee('NPR 2,500.00', false);

        $component
            ->set('hasPayments', 'yes')
            ->assertSee('PRM001')
            ->assertDontSee('PRM002');

        $component->call('exportCsv')
            ->assertFileDownloaded(fn (string $name) => str_contains($name, 'membership-report'));

        $component->call('exportXlsx')
            ->assertFileDownloaded(fn (string $name) => str_contains($name, 'membership-report') && str_ends_with($name, '.xlsx'));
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
