<?php

namespace Tests\Feature\Admin\Membership;

use App\Http\Middleware\InitializeTenancyByNestedHost;
use App\Livewire\Admin\Membership\MemberForm;
use App\Models\AdminUser;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\PaymentMethod;
use App\Models\Permission;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression cover for the admin member-detail → "Invoices & Payments" tab.
 *
 * The 500: `payment_methods` was converted to hybrid-JSON i18n
 * (2026_07_09_000003_convert_payment_methods_to_hybrid_json_i18n), which makes
 * `PaymentMethod::$name` a JSON base column cast to ARRAY. The invoices tab
 * echoed `{{ $invoice->paymentMethod?->name }}`, and Blade's `e()` →
 * `htmlspecialchars(array)` → TypeError → HTTP 500.
 *
 * The bug only fires when a member has an invoice whose `payment_method_id` is
 * set — hence the three data shapes below (with method / null method / no
 * invoices), so a future change cannot pass by accident on the empty path.
 */
class MemberFormInvoicesTabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The admin panel lives on routes/tenant-web.php, so a plain
        // `$this->get('/admin/...')` 404s in this harness unless tenancy is
        // resolved. Same idiom as IdCardsPageTabsTest — strip the tenancy
        // identification middleware so the HTTP smoke below still exercises the
        // real `auth:admin` + `admin.permission:*` + layout path.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByNestedHost::class,
        ]);
    }

    /**
     * THE REGRESSION. A member with an invoice that carries a payment method:
     * the tab must render the method's LOCALIZED NAME, not blow up on the raw
     * `{"en":..,"ne":..}` translation map.
     */
    public function test_invoices_tab_renders_the_payment_method_name_for_an_invoice_with_a_method(): void
    {
        $admin = $this->adminWithMembershipManage();
        $method = $this->paymentMethod(['name_en' => 'Khalti Wallet', 'name_ne' => 'खल्ती वालेट']);
        $member = $this->memberWithInvoice(['payment_method_id' => $method->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'invoices')
            ->assertOk()
            // The localized string — NOT the JSON map, and NOT the literal
            // "Array" that a naive `(string)` cast would emit.
            ->assertSee('Khalti Wallet')
            ->assertDontSee('Array')
            ->assertDontSee('{"en"', escape: false);
    }

    /**
     * A payment method with NO english value still must not 500 — `localized()`
     * falls back through the chain to the first non-empty translation.
     */
    public function test_invoices_tab_falls_back_to_another_locale_when_english_is_empty(): void
    {
        $admin = $this->adminWithMembershipManage();
        $method = $this->paymentMethod(['name_en' => '', 'name_ne' => 'नगद']);
        $member = $this->memberWithInvoice(['payment_method_id' => $method->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'invoices')
            ->assertOk()
            ->assertSee('नगद')
            ->assertDontSee('Array');
    }

    /**
     * Negative control #1 — an invoice with NO payment method. This path never
     * dereferenced the JSON base (`?->` short-circuits), so it was green BEFORE
     * the fix too. It is here to prove the failure above is caused by the
     * payment-method read specifically, not by the tab rendering at all.
     */
    public function test_invoices_tab_renders_an_invoice_with_no_payment_method(): void
    {
        $admin = $this->adminWithMembershipManage();
        $member = $this->memberWithInvoice(['payment_method_id' => null]);

        Livewire::actingAs($admin, 'admin')
            ->test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'invoices')
            ->assertOk()
            ->assertSee('INV-REG-001');
    }

    /**
     * Negative control #2 — a member with NO invoices at all renders the empty
     * state. (The owner's "member without invoices" edge case.)
     */
    public function test_invoices_tab_renders_the_empty_state_for_a_member_with_no_invoices(): void
    {
        $admin = $this->adminWithMembershipManage();
        $member = Member::factory()->create();

        Livewire::actingAs($admin, 'admin')
            ->test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'invoices')
            ->assertOk()
            ->assertSee('This member has no invoices yet.');
    }

    /**
     * Page-level HTTP smoke. `Livewire::test()` renders only the component
     * fragment and never runs route middleware (web/CLAUDE.md rule #10), so the
     * "does the admin page actually load?" assertion has to go over HTTP.
     */
    public function test_the_member_detail_page_loads_over_http_for_a_member_with_invoices(): void
    {
        $admin = $this->adminWithMembershipManage();
        $method = $this->paymentMethod(['name_en' => 'Khalti Wallet']);
        $member = $this->memberWithInvoice(['payment_method_id' => $method->id]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/members/'.$member->id)
            ->assertOk();
    }

    // --- fixtures -----------------------------------------------------------

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function paymentMethod(array $attributes = []): PaymentMethod
    {
        return PaymentMethod::query()->create(array_merge([
            'code' => 'khalti',
            'driver' => PaymentMethod::DRIVER_GATEWAY,
            'name_en' => 'Khalti Wallet',
            'name_ne' => 'खल्ती वालेट',
            'is_active' => true,
            'sort_order' => 10,
        ], $attributes));
    }

    /**
     * A member carrying exactly one invoice. `$invoice` overrides are merged
     * onto the invoice row.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function memberWithInvoice(array $invoice = []): Member
    {
        $member = Member::factory()->create();

        $request = MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'membership_type_id' => $member->membership_type_id,
        ]);

        Invoice::query()->create(array_merge([
            'membership_request_id' => $request->id,
            'member_id' => $member->id,
            'amount_npr' => 1500.00,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'reference_no' => 'INV-REG-001',
            'issued_at' => now(),
            'due_at' => now()->addDays(30),
        ], $invoice));

        return $member;
    }

    private function adminWithMembershipManage(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.members.manage'],
            ['display_name' => 'Membership members manage', 'group' => 'membership'],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();

        return $admin;
    }
}
