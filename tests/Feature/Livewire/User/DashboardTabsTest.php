<?php

namespace Tests\Feature\Livewire\User;

use App\Http\Middleware\CheckModuleEnabled;
use App\Livewire\User\Dashboard\DashboardTabs;
use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DashboardTabsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            CheckModuleEnabled::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.cms_pages'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();

        // A payment method is needed for invoices/renewal preview.
        $this->seed(\Database\Seeders\PaymentMethodSeeder::class);
    }

    private function makeInvoice(array $attributes): Invoice
    {
        // Resolve the owning member's request when the caller passes member_id
        // but omits membership_request_id ENTIRELY. An explicit
        // 'membership_request_id' => null is respected as-is (some tests need a
        // null request to exercise the member-relation ownership branch).
        if (! array_key_exists('membership_request_id', $attributes) && ! empty($attributes['member_id'])) {
            $member = Member::query()->find($attributes['member_id']);
            $attributes['membership_request_id'] = MembershipRequest::query()
                ->where('user_id', $member?->user_id)
                ->value('id');
        }

        return Invoice::query()->create(array_merge([
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'amount_npr' => 1000,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'REF-'.uniqid(),
        ], $attributes));
    }

    private function paidType(): MembershipType
    {
        return MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 3000,
        ]);
    }

    private function memberWithActiveTerm(User $user, MembershipType $type, array $termOverrides = []): Member
    {
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_lifetime' => $type->is_lifetime,
            'is_active' => true,
        ]);

        Membership::factory()->create(array_merge([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
            'term_start' => now()->subMonths(6),
            'term_end' => now()->addMonths(6),
            'is_lifetime' => $type->is_lifetime,
            'grace_expires_at' => now()->addMonths(6)->endOfDay()->addDays(7),
        ], $termOverrides));

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        return $member->fresh();
    }

    public function test_full_page_route_renders_with_tab_strip(): void
    {
        $type = $this->paidType();
        $user = User::factory()->create(['is_member' => true]);
        $this->memberWithActiveTerm($user, $type);

        $this->actingAs($user, 'web')
            ->get(route('dashboard.overview'))
            ->assertOk()
            ->assertSeeLivewire(DashboardTabs::class)
            ->assertSeeText(__('member_dashboard.tabs.overview'))
            ->assertSeeText(__('member_dashboard.tabs.payments'))
            ->assertSeeText(__('member_dashboard.tabs.renewal'));
    }

    public function test_payments_tab_lists_only_the_members_own_invoices(): void
    {
        $type = $this->paidType();

        $user = User::factory()->create(['is_member' => true]);
        $member = $this->memberWithActiveTerm($user, $type);

        $other = User::factory()->create(['is_member' => true]);
        $otherMember = $this->memberWithActiveTerm($other, $type);

        $this->makeInvoice([
            'member_id' => $member->id,
            'amount_npr' => 1500,
            'reference_no' => 'MINE-REF-001',
        ]);

        $this->makeInvoice([
            'member_id' => $otherMember->id,
            'amount_npr' => 9999,
            'reference_no' => 'THEIRS-REF-001',
        ]);

        // Outstanding summary + per-invoice status badge come from the SAME
        // ownership-scoped query; the other member's invoice must never appear.
        Livewire::actingAs($user, 'web')
            ->test(DashboardTabs::class, ['tab' => 'payments'])
            ->assertSet('tab', 'payments')
            ->assertSee('MINE-REF-001')
            ->assertDontSee('THEIRS-REF-001')
            ->assertSeeText(__('payments.status.issued'));
    }

    public function test_ownership_cannot_be_crossed_via_invoice_detail(): void
    {
        $type = $this->paidType();

        $user = User::factory()->create(['is_member' => true]);
        $this->memberWithActiveTerm($user, $type);

        $other = User::factory()->create(['is_member' => true]);
        $otherMember = $this->memberWithActiveTerm($other, $type);

        $foreignInvoice = $this->makeInvoice([
            'member_id' => $otherMember->id,
            'membership_request_id' => MembershipRequest::factory()->create([
                'user_id' => $other->id,
                'membership_type_id' => $type->id,
            ])->id,
            'reference_no' => 'FOREIGN-REF-001',
        ]);

        // The reused invoice-detail page enforces ownership in mount(); a member
        // hitting another member's invoice id gets a 403, not the slip uploader.
        $this->actingAs($user, 'web')
            ->get(route('dashboard.payments.show', $foreignInvoice->id))
            ->assertForbidden();
    }

    public function test_member_can_open_own_invoice_owned_only_via_member_id(): void
    {
        // Defense-in-depth: an invoice can be owned by the authed user via its
        // member_id while its membership_request belongs to a DIFFERENT user
        // (e.g. a renewal/member-imported invoice attached to an unrelated
        // request row). The OLD request-only check would have 403'd a genuinely
        // owned invoice; the hardened Show::mount() must allow it via the member
        // relation. (membership_request_id is NOT NULL in this schema, so we use
        // a mismatched request rather than a null one to exercise the branch.)
        $type = $this->paidType();

        $user = User::factory()->create(['is_member' => true]);
        $member = $this->memberWithActiveTerm($user, $type);

        $stranger = User::factory()->create(['is_member' => true]);
        $strangerRequest = MembershipRequest::factory()->create([
            'user_id' => $stranger->id,
            'membership_type_id' => $type->id,
        ]);

        $invoice = $this->makeInvoice([
            'member_id' => $member->id,                       // owned by $user
            'membership_request_id' => $strangerRequest->id,  // request is NOT $user's
            'invoice_type' => 'renewal',
            'amount_npr' => 4242,
            'reference_no' => 'OWN-VIA-MEMBER-001',
        ]);

        // No 403 (assertOk) proves the member-relation ownership branch allowed
        // it despite the mismatched request; the rendered detail (amount + the
        // payable panel) confirms the real Show page loaded, not an error page.
        //
        // The panel is asserted rather than the payment history, because the
        // history block now renders only when a payment row exists (this invoice
        // has none). The invoice is `issued` with nothing submitted, so
        // MemberInvoiceState resolves it to NOT_SUBMITTED → the "Pay this
        // invoice" panel. See App\Support\Payments\MemberInvoiceState.
        Livewire::actingAs($user, 'web')
            ->test(\App\Livewire\User\Invoices\Show::class, ['invoice' => $invoice])
            ->assertOk()
            ->assertSee('NPR 4,242.00')
            ->assertSeeText(__('member_dashboard.invoices.pay.title'));
    }

    public function test_member_cannot_open_foreign_invoice_owned_via_neither_relation(): void
    {
        // The member-relation branch must stay fail-closed: an invoice owned by
        // another member (member_id) AND whose request belongs to that other
        // member is still a 403 for the authed user.
        $type = $this->paidType();

        $user = User::factory()->create(['is_member' => true]);
        $this->memberWithActiveTerm($user, $type);

        $other = User::factory()->create(['is_member' => true]);
        $otherMember = $this->memberWithActiveTerm($other, $type);

        $foreignInvoice = $this->makeInvoice([
            'member_id' => $otherMember->id,
            'invoice_type' => 'renewal',
            'reference_no' => 'FOREIGN-VIA-MEMBER-001',
        ]);

        $this->actingAs($user, 'web')
            ->get(route('dashboard.payments.show', $foreignInvoice->id))
            ->assertForbidden();
    }

    public function test_renewal_tab_shows_upcoming_invoice_when_one_is_issued(): void
    {
        $type = $this->paidType();
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->memberWithActiveTerm($user, $type);

        $currentTerm = $member->currentMembershipTerm;

        $this->makeInvoice([
            'member_id' => $member->id,
            'renewal_for_membership_id' => $currentTerm->id,
            'invoice_type' => 'renewal',
            'amount_npr' => 3000,
            'reference_no' => 'RENEW-REF-777',
            'due_at' => now()->addDays(14),
        ]);

        Livewire::actingAs($user, 'web')
            ->test(DashboardTabs::class, ['tab' => 'renewal'])
            ->assertSet('tab', 'renewal')
            ->assertSeeText(__('member_dashboard.renewal.upcoming_title'))
            ->assertSee('RENEW-REF-777')
            ->assertSeeText(__('member_dashboard.renewal.pay_now'));
    }

    public function test_renewal_tab_shows_next_renewal_preview_when_not_yet_invoiced(): void
    {
        $type = $this->paidType();
        $user = User::factory()->create(['is_member' => true]);
        $this->memberWithActiveTerm($user, $type);

        Livewire::actingAs($user, 'web')
            ->test(DashboardTabs::class, ['tab' => 'renewal'])
            ->assertSeeText(__('member_dashboard.renewal.next_title'))
            ->assertSeeText(__('member_dashboard.renewal.not_invoiced_note'))
            ->assertDontSee(__('member_dashboard.renewal.upcoming_title'));
    }

    public function test_renewal_tab_handles_lifetime_member_gracefully(): void
    {
        $type = MembershipType::factory()->create([
            'is_lifetime' => true,
            'period_months' => 0,
            'default_renewal_charge' => 0,
        ]);

        $user = User::factory()->create(['is_member' => true]);
        $this->memberWithActiveTerm($user, $type, [
            'term_end' => null,
            'is_lifetime' => true,
            'grace_expires_at' => null,
        ]);

        Livewire::actingAs($user, 'web')
            ->test(DashboardTabs::class, ['tab' => 'renewal'])
            ->assertSeeText(__('member_dashboard.renewal.lifetime_title'))
            ->assertDontSee(__('member_dashboard.renewal.upcoming_title'));
    }

    public function test_renewal_tab_handles_member_without_membership_gracefully(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        // No Member row at all — must degrade to a friendly info card, not 500.
        Livewire::actingAs($user, 'web')
            ->test(DashboardTabs::class, ['tab' => 'renewal'])
            ->assertOk()
            ->assertSeeText(__('member_dashboard.renewal.title'));
    }

    public function test_switch_tab_only_accepts_whitelisted_tabs(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        Livewire::actingAs($user, 'web')
            ->test(DashboardTabs::class)
            ->assertSet('tab', 'overview')
            ->call('switchTab', 'payments')->assertSet('tab', 'payments')
            ->call('switchTab', 'renewal')->assertSet('tab', 'renewal')
            ->call('switchTab', 'bogus')->assertSet('tab', 'renewal');
    }

    public function test_payments_and_renewal_tabs_render_in_nepali_locale(): void
    {
        // CLAUDE.md requires testing both locales. Assert the literal Nepali
        // strings from lang/ne/member_dashboard.php render under the ne locale.
        app()->setLocale('ne');

        $type = $this->paidType();
        $user = User::factory()->create(['is_member' => true]);
        $this->memberWithActiveTerm($user, $type);

        // Payments tab — "भुक्तानी" (tabs.payments) + history title.
        Livewire::actingAs($user, 'web')
            ->test(DashboardTabs::class, ['tab' => 'payments'])
            ->assertSeeText('भुक्तानी')
            ->assertSeeText('बीजक र भुक्तानी स्थिति');

        // Renewal tab — next-renewal heading "अर्को नवीकरण" (renewal.next_title).
        Livewire::actingAs($user, 'web')
            ->test(DashboardTabs::class, ['tab' => 'renewal'])
            ->assertSeeText('अर्को नवीकरण');
    }

    public function test_reused_invoice_list_renders_in_nepali_on_payments_tab(): void
    {
        // Closes the gap browser-verification found: the nested invoice list
        // (App\Livewire\User\Invoices\Index) previously showed English chrome
        // under the ne locale. Every string the list renders must be Devanagari.
        //
        // The list is now a TAB BAR + CARDS, not a <select> + <table>, so the old
        // column-header assertions (सन्दर्भ / रकम / कार्यहरू) no longer exist as
        // chrome — the same INTENT is asserted against the new markup: the tab
        // labels, the state badge, the meta line and the CTAs.
        app()->setLocale('ne');

        $type = $this->paidType();
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->memberWithActiveTerm($user, $type);

        // An issued invoice forces the rows (not the empty state) to render.
        $this->makeInvoice([
            'member_id' => $member->id,
            'reference_no' => 'NE-TABLE-001',
            'amount_npr' => 2500,
        ]);

        $component = Livewire::actingAs($user, 'web')
            ->test(DashboardTabs::class, ['tab' => 'payments']);

        // The reused list renders inside the tab, so its strings are in the HTML.
        $component
            ->assertSee('NE-TABLE-001')                       // the rows did render
            ->assertSeeText('जारी')                            // "Issued" tab (the default/active one)
            ->assertSeeText('भुक्तानी भएको')                    // "Paid" tab
            ->assertSeeText('सबै')                             // "All" tab
            ->assertSeeText('भुक्तानी बाँकी')                   // state badge: Unpaid
            ->assertSeeText('जारी मिति')                       // meta line: Issued
            ->assertSeeText('विवरण हेर्नुहोस्')                  // "View details" action
            ->assertSeeText('भुक्तानी पेस गर्नुहोस्')            // "Submit payment" CTA (issued, nothing submitted)
            // And no leakage of English chrome.
            ->assertDontSeeText('Submit payment')
            ->assertDontSeeText('View details')
            ->assertDontSeeText('Unpaid');
    }
}
