<?php

namespace Tests\Feature\Livewire\User\Invoices;

use App\Http\Middleware\CheckModuleEnabled;
use App\Livewire\User\Dashboard\DashboardTabs;
use App\Livewire\User\Invoices\Index;
use App\Livewire\User\Invoices\Show;
use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * HTTP-level regression guard for the member invoice pages.
 *
 * WHY HTTP AND NOT Livewire::test(): App\Livewire\User\Invoices\{Index,Show}
 * are routed FULL-PAGE in routes/tenant-web.php. A full-page Livewire component
 * must declare a layout; when it does not, Livewire falls back to its built-in
 * default `components.layouts.app`, which this project does not have, and the
 * request dies with MissingLayoutException (HTTP 500).
 *
 * Livewire::test() renders only the component FRAGMENT — it never runs
 * HandlesPageComponents::__invoke(), so it never resolves a layout and CANNOT
 * catch that failure. That is precisely how the 500 on /dashboard/invoices
 * reached production: DashboardTabsTest already GETs dashboard.payments.show,
 * but only ever asserts 403 (Show::mount() aborts before the layout is
 * resolved), so no test ever drove these routes to a 200.
 *
 * These tests therefore go through the real middleware + render stack and
 * assert a 200 whose body is a FULL HTML DOCUMENT (<!DOCTYPE html>), which is
 * only true when the layout genuinely wrapped the component.
 *
 * THE LAYOUT IS layouts.you — the "You" app shell (public navbar + the shared
 * bottom bar, no site footer, no dark admin sidebar), NOT layouts.dashboard.
 * Both invoice pages are /you shortcut destinations (MemberShortcuts →
 * MemberShell), so assertRenderedInsideLayout() checks the shell's own markers
 * rather than just "some layout ran": a silent swap back to the admin shell
 * would still emit one <!DOCTYPE html> and would otherwise pass unnoticed.
 */
class MemberInvoicesRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Same harness as tests/Feature/Livewire/User/DashboardTabsTest.php:
        // the invoice routes sit in the `module:cms_pages` + `auth:web` group in
        // routes/tenant-web.php, which is only reachable through domain-based
        // tenancy identification.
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

        $this->seed(\Database\Seeders\PaymentMethodSeeder::class);
    }

    /**
     * An approved member: User + Member + active Membership term.
     */
    private function approvedMember(User $user): Member
    {
        $type = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 3000,
        ]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_lifetime' => false,
            'is_active' => true,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
            'term_start' => now()->subMonths(6),
            'term_end' => now()->addMonths(6),
            'is_lifetime' => false,
            'grace_expires_at' => now()->addMonths(6)->endOfDay()->addDays(7),
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        return $member->fresh();
    }

    private function makeInvoice(array $attributes): Invoice
    {
        // invoices.membership_request_id is NOT NULL with no default in this
        // schema, so an invoice created from a member_id alone must still carry
        // that member's request. Same resolution as DashboardTabsTest::makeInvoice.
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

    /**
     * The pending applicant from the production repro: submitted the
     * registration wizard, so there is a User + MembershipRequest + Invoice, but
     * NO Member row yet (not approved). This is the user that hit the 500 via
     * /register/submitted -> "View my invoices".
     */
    private function pendingApplicant(): array
    {
        $type = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 1500,
        ]);

        $user = User::factory()->create(['is_member' => false]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        $invoice = $this->makeInvoice([
            'membership_request_id' => $request->id,
            'amount_npr' => 1500,
            'reference_no' => 'APPLICANT-REF-001',
        ]);

        return [$user, $invoice];
    }

    /**
     * A full-page Livewire response must be a complete HTML document. A missing
     * layout either throws MissingLayoutException (500) or, if a bare fragment
     * were ever returned, would lack <!DOCTYPE html> — this assertion is what
     * makes the test layout-sensitive rather than component-sensitive.
     */
    private function assertRenderedInsideLayout(\Illuminate\Testing\TestResponse $response): void
    {
        $html = $response->getContent();

        $this->assertStringContainsString('<!DOCTYPE html>', $html, 'Full-page Livewire response is not a complete HTML document — the layout did not wrap the component.');
        $this->assertStringContainsString('</html>', $html);
        $this->assertSame(1, substr_count($html, '<!DOCTYPE html>'), 'The layout was applied more than once.');

        // ...and it is the YOU SHELL, not the dark admin shell. The invoice pages
        // are /you sub-pages: they render the shell's "‹ You" header and must
        // never render layouts/dashboard's sidebar.
        $this->assertStringContainsString('data-you-page-header', $html, 'Expected the You shell (layouts.you) sub-page header.');
        $this->assertStringNotContainsString('data-dashboard-sidebar', $html, 'The dark admin sidebar leaked into a member invoice page.');
    }

    public function test_member_invoices_index_renders_full_page_inside_the_you_shell(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);

        $this->makeInvoice([
            'member_id' => $member->id,
            'amount_npr' => 2500,
            'reference_no' => 'INDEX-REF-001',
        ]);

        $response = $this->actingAs($user, 'web')->get(route('dashboard.invoices.index'));

        $response->assertOk()
            ->assertSeeLivewire(Index::class)
            ->assertSee('INDEX-REF-001');

        $this->assertRenderedInsideLayout($response);
    }

    public function test_member_invoice_detail_renders_full_page_inside_the_you_shell(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);

        $invoice = $this->makeInvoice([
            'member_id' => $member->id,
            'amount_npr' => 4242,
            'reference_no' => 'SHOW-REF-001',
        ]);

        $response = $this->actingAs($user, 'web')->get(route('dashboard.payments.show', $invoice->id));

        $response->assertOk()
            ->assertSeeLivewire(Show::class)
            ->assertSee('NPR 4,242.00');

        $this->assertRenderedInsideLayout($response);
    }

    public function test_pending_applicant_can_open_invoices_index_from_register_submitted(): void
    {
        // The exact production repro: /register/submitted -> "View my invoices".
        // The applicant has NO Member row, so the layout must stay null-safe.
        [$user, $invoice] = $this->pendingApplicant();

        $this->assertNull($user->member, 'Fixture invalid: the applicant must NOT have a Member row.');

        $response = $this->actingAs($user, 'web')->get(route('dashboard.invoices.index'));

        $response->assertOk()
            ->assertSeeLivewire(Index::class)
            ->assertSee('APPLICANT-REF-001');

        $this->assertRenderedInsideLayout($response);
    }

    public function test_pending_applicant_can_open_their_invoice_detail(): void
    {
        [$user, $invoice] = $this->pendingApplicant();

        $response = $this->actingAs($user, 'web')->get(route('dashboard.payments.show', $invoice->id));

        $response->assertOk()
            ->assertSeeLivewire(Show::class)
            ->assertSee('NPR 1,500.00');

        $this->assertRenderedInsideLayout($response);
    }

    public function test_nested_invoice_list_inside_dashboard_tabs_is_unaffected_by_the_layout_attribute(): void
    {
        // SAFETY GUARD for the fix: Index is ALSO rendered NESTED inside
        // DashboardTabs (the Payments tab). Livewire only reads the #[Layout]
        // attribute in HandlesPageComponents::__invoke() (the full-page route
        // path), and SupportPageComponents::intercept...() wraps its handler in
        // once() so only the PARENT-MOST component's layout config is used.
        // Adding #[Layout] to Index must therefore neither break the nested
        // render nor inject a second layout inside the parent's page.
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);

        $this->makeInvoice([
            'member_id' => $member->id,
            'amount_npr' => 2500,
            'reference_no' => 'NESTED-REF-001',
        ]);

        $response = $this->actingAs($user, 'web')->get(route('dashboard.overview', ['tab' => 'payments']));

        $response->assertOk()
            ->assertSeeLivewire(DashboardTabs::class)
            ->assertSeeLivewire(Index::class)
            // The nested list really did render inside the parent's page.
            ->assertSee('NESTED-REF-001')
            ->assertSeeText(__('member_dashboard.tabs.payments'));

        // Exactly one layout — the PARENT's. If the nested child's #[Layout]
        // leaked into the nested render we would see a second document here.
        $this->assertRenderedInsideLayout($response);
    }
}
