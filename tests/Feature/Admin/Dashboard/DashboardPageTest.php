<?php

namespace Tests\Feature\Admin\Dashboard;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Support\Settings\Settings;
use Illuminate\Support\Str;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DashboardPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        Settings::flushCache();
    }

    public function test_admin_with_permission_can_view_dashboard_insights(): void
    {
        $membershipType = MembershipType::factory()->create([
            'name_en' => 'Premium',
        ]);

        $member = Member::factory()->create([
            'membership_type_id' => $membershipType->id,
        ]);

        $activeMembership = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subMonths(2),
            'term_end' => now()->addMonths(10),
            'grace_expires_at' => now()->addMonths(10)->addDays(7),
        ]);

        $membershipRequest = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'pending_review',
            'submitted_at' => now()->subDay(),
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
            'member_id' => $member->id,
            'membership_term_id' => $activeMembership->id,
            'payment_method_id' => $paymentMethod->id,
            'amount_npr' => 2750,
            'status' => Invoice::STATUS_PAID,
            'invoice_type' => 'initial',
            'issued_at' => now()->subDays(5),
            'scheduled_for' => null,
            'paid_at' => now()->subDays(2),
            'reference_no' => 'INV-'.Str::upper(Str::random(6)),
        ]);

        Payment::query()->create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $paymentMethod->id,
            'method' => 'manual_slip',
            'source' => 'manual_slip',
            'amount_npr' => 2750,
            'status' => Payment::STATUS_SUCCEEDED,
            'review_channel' => 'manual',
            'txn_ref' => 'INV-TEST',
            'submitted_by' => $member->user_id,
            'submitted_at' => now()->subDays(2),
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);

        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->firstOrCreate(
            ['name' => 'admin.dashboard.view'],
            [
                'display_name' => 'Admin dashboard view',
                'group' => 'admin',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        $response = $this->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSeeText(__('dashboard.metrics.total_members'));
        $response->assertSeeText(__('dashboard.metrics.membership_requests'));
        $response->assertSeeText(__('dashboard.metrics.board_members'));
    }

    public function test_invoices_card_is_hidden_when_payments_module_is_disabled(): void
    {
        // payments default_install is false → the card must not render.
        $admin = $this->actingAsDashboardAdmin();

        $response = $this->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertDontSeeText(__('dashboard.cards.invoices_vs_payments'));
    }

    public function test_invoices_card_renders_when_payments_module_is_enabled(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => true]);
        Settings::flushCache();

        $this->actingAsDashboardAdmin();

        $response = $this->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSeeText(__('dashboard.cards.invoices_vs_payments'));
    }

    private function actingAsDashboardAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->firstOrCreate(
            ['name' => 'admin.dashboard.view'],
            ['display_name' => 'Admin dashboard view', 'group' => 'admin'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
