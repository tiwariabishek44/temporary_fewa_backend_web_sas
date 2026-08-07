<?php

namespace Tests\Feature\You;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\Notification;
use App\Models\Province;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Members\MemberShell;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * The "You" app shell (resources/views/layouts/you.blade.php).
 *
 * /you and the six pages its shortcut grid links to (plus the invoice detail
 * reached from the Invoices tile) must all render ONE chrome: the public navbar
 * + the SAME public bottom bar /you renders, and NO site footer. These have to
 * be HTTP tests: Livewire::test() renders only the component fragment, so it
 * cannot see the layout at all.
 */
class YouShellTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    /** The <footer> of the public visitor site (components/public/footer.blade.php). */
    private const FOOTER_MARKER = 'data-public-footer';

    /** The shared 5-tab bottom bar (components/public/app-bottom-nav.blade.php). */
    private const BOTTOM_NAV_MARKER = 'data-app-bottom-nav';

    /** The shell's "‹ You" sub-page header (components/you/page-header.blade.php). */
    private const PAGE_HEADER_MARKER = 'data-you-page-header';

    /**
     * The toast root (components/layout/toast-manager.blade.php). Four shell pages
     * confirm their actions ONLY via a Livewire `notify` event — slip upload,
     * profile save, ticket create/reply, mark-notification-read — and the vanilla
     * listener in resources/js/app.js needs this element. Without it those
     * confirmations vanish silently, which is exactly the kind of regression the
     * move off layouts.dashboard could introduce.
     */
    private const TOAST_ROOT_MARKER = 'data-toast-root';

    private Tenant $tenant;

    private string $host = 'you-shell-test.example';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);

        // Slug MUST be 'ncda'. Two of the modules exercised below are hard-locked
        // with `only_tenants => ['ncda']` in config/modules.php —
        // availability_networks (the orphaned page this shell must resurface) and
        // ncda_business_directory (a member page that STAYED on layouts/dashboard,
        // used here to prove the shared web-push opt-in still renders there).
        // Settings::isModuleEnabled() checks only_tenants FIRST and short-circuits,
        // so on any other slug those modules can never be enabled and the tests
        // would assert against a gate that is closed for the wrong reason.
        $this->tenant = $this->createTestTenant('ncda');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => $this->host,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    /**
     * Every path the shell covers. The invoice detail is seeded lazily by the
     * caller because it needs an owned Invoice row.
     *
     * @return array<string, string>
     */
    private function shellPaths(): array
    {
        return [
            'hub' => '/you',
            // NO 'profile' entry. /dashboard/profile is no longer a page in this
            // shell — the profile renders on the hub itself, and the old path is
            // kept only as a redirect to it (asserted in YouProfileMergeTest).
            'id-card' => '/dashboard/id-card',
            'notifications' => '/dashboard/notifications',
            'invoices' => '/dashboard/invoices',
            'overview' => '/dashboard/overview',
            'support' => '/dashboard/support',
        ];
    }

    private function member(): User
    {
        return $this->tenant->run(function (): User {
            $user = User::factory()->create(['is_member' => true]);
            Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

            return $user->fresh();
        });
    }

    /**
     * NOTE: deliberately NOT named get() — that would clash with
     * MakesHttpRequests::get(string $uri, array $headers = []).
     */
    private function visit(string $path, ?User $user = null): TestResponse
    {
        if ($user) {
            $this->actingAs($user, 'web');
        }

        return $this->get("http://{$this->host}{$path}");
    }

    /** The rendered bottom bar, so two pages' bars can be compared byte-for-byte. */
    private function bottomNav(string $html): string
    {
        $this->assertMatchesRegularExpression(
            '/<nav [^>]*'.self::BOTTOM_NAV_MARKER.'/',
            $html,
            'Expected the shared bottom nav to be rendered.'
        );

        preg_match('/<nav\b[^>]*'.self::BOTTOM_NAV_MARKER.'.*?<\/nav>/s', $html, $matches);

        return $matches[0];
    }

    public function test_every_shell_page_renders_the_bottom_bar_and_no_site_footer(): void
    {
        $user = $this->member();

        foreach ($this->shellPaths() as $name => $path) {
            $response = $this->visit($path, $user);

            $response->assertOk();
            $response->assertSee(self::BOTTOM_NAV_MARKER, false);
            $response->assertSee(self::TOAST_ROOT_MARKER, false);
            $response->assertDontSee(self::FOOTER_MARKER, false);

            $this->assertStringNotContainsString(
                'data-dashboard-sidebar',
                $response->getContent(),
                "[{$name}] must not render the dark admin sidebar."
            );
        }
    }

    public function test_invoice_detail_renders_the_shell(): void
    {
        $user = $this->member();

        // invoices.membership_request_id is NOT NULL with no default, so the row
        // needs a request even though Invoices\Show resolves ownership from EITHER
        // the request or the member. Both point at this user, which is what the
        // page's fail-closed ownership check requires.
        $invoice = $this->tenant->run(function () use ($user) {
            $request = MembershipRequest::factory()->create([
                'user_id' => $user->id,
                'membership_type_id' => $user->member->membership_type_id,
            ]);

            return Invoice::create([
                'membership_request_id' => $request->id,
                'member_id' => $user->member->id,
                'amount_npr' => 500,
                'status' => Invoice::STATUS_ISSUED,
                'invoice_type' => 'renewal',
                'issued_at' => now(),
                'reference_no' => 'INV-SHELL-'.uniqid(),
            ]);
        });

        $response = $this->visit("/dashboard/invoices/{$invoice->id}", $user);

        $response->assertOk();
        $response->assertSee(self::BOTTOM_NAV_MARKER, false);
        $response->assertDontSee(self::FOOTER_MARKER, false);
        $response->assertSee(__('nav.you.invoice_detail'));

        // This page's manual-slip upload confirms ONLY through a `notify` toast.
        $response->assertSee(self::TOAST_ROOT_MARKER, false);
    }

    /**
     * The bar must never MORPH: a sub-page renders exactly the bar /you renders
     * for this tenant (same tabs, same active states). Asserting equality — not a
     * tab count — keeps this correct on tenants whose module gating collapses a
     * middle tab onto the fallback chain.
     */
    public function test_sub_pages_render_the_same_bottom_bar_as_the_hub(): void
    {
        $user = $this->member();

        $hubNav = $this->bottomNav($this->visit('/you', $user)->assertOk()->getContent());

        foreach ($this->shellPaths() as $name => $path) {
            $nav = $this->bottomNav($this->visit($path, $user)->assertOk()->getContent());

            $this->assertSame($hubNav, $nav, "[{$name}] rendered a different bottom bar than /you.");
        }
    }

    /** The "You" tab stays lit across the whole shell, not just on /you + profile. */
    public function test_you_tab_is_active_on_every_shell_page(): void
    {
        $user = $this->member();

        foreach ($this->shellPaths() as $name => $path) {
            $nav = $this->bottomNav($this->visit($path, $user)->assertOk()->getContent());

            $this->assertStringContainsString(
                'mobile-bottom-nav__item--you mobile-bottom-nav__item--active',
                $nav,
                "[{$name}] did not mark the You tab active."
            );
        }
    }

    /** The shell hosts the member pages, and the pages themselves still render. */
    public function test_shell_sub_pages_render_a_back_to_you_header_with_the_page_title(): void
    {
        $user = $this->member();

        // (This used to assert on /dashboard/profile. That page is gone — the
        // profile lives on the hub now — so the explicit-@section('title') case is
        // covered by the ID-card page instead.)
        $this->visit('/dashboard/id-card', $user)
            ->assertOk()
            ->assertSee(self::PAGE_HEADER_MARKER, false)     // the ‹ back header
            ->assertSee(__('nav.bottom.you'));               // its back-link label ("Profile")

        // No @section('title') and no Livewire $title: the header + <title> fall
        // back to the MemberShortcuts SSOT label for the route.
        $this->visit('/dashboard/support', $user)
            ->assertOk()
            ->assertSee(self::PAGE_HEADER_MARKER, false)
            ->assertSee(__('nav.you.support'));

        // The hub itself is the destination — it gets no back header.
        $this->visit('/you', $user)
            ->assertOk()
            ->assertDontSee(self::PAGE_HEADER_MARKER, false);
    }

    public function test_you_page_no_longer_renders_the_footer_or_the_redundant_profile_link(): void
    {
        $user = $this->member();

        $response = $this->visit('/you', $user);

        $response->assertOk();
        $response->assertDontSee(self::FOOTER_MARKER, false);
        $response->assertDontSee('Manage profile &amp; documents', false);

        // The Profile TILE is gone (the hub IS the profile — a tile here would
        // navigate from /you to /you). Asserted on the tile's own marker, NOT on
        // its label: __('nav.you.profile') is the word "Profile", which the bottom
        // bar now also renders, so a label assertion would pass either way and
        // prove nothing. Logout survives.
        $response->assertDontSee('data-you-shortcut="profile"', false);
        $response->assertSee('data-you-shortcut="notifications"', false);
        $response->assertSee(__('nav.actions.logout'));
    }

    public function test_guest_you_page_has_no_footer_either(): void
    {
        $response = $this->visit('/you');

        $response->assertOk();
        $response->assertSee('type="password"', false);
        $response->assertDontSee(self::FOOTER_MARKER, false);
    }

    /**
     * REGRESSION GUARD for the <head> factoring: layouts/public still renders the
     * full visitor chrome. If layouts/partials/public-head or layouts/public were
     * broken by the extraction, this is what catches it.
     */
    public function test_public_pages_still_render_the_site_footer(): void
    {
        $response = $this->visit('/news');

        $response->assertOk();
        $response->assertSee(self::FOOTER_MARKER, false);
        $response->assertSee(self::BOTTOM_NAV_MARKER, false);
        $response->assertSee('--color-primary', false); // theme CSS vars from the shared <head>
    }

    /** The shell list is derived from the shortcut grid — they cannot drift. */
    public function test_shell_routes_cover_every_shortcut_destination(): void
    {
        $shortcuts = \App\Support\Members\MemberShortcuts::routes();

        foreach ($shortcuts as $route) {
            $this->assertTrue(
                MemberShell::isSubPage($route),
                "Shortcut route [{$route}] is not part of the You shell."
            );
        }

        $this->assertTrue(MemberShell::isShellRoute('public.you'));
        $this->assertTrue(MemberShell::isSubPage('dashboard.payments.show'));
        $this->assertFalse(MemberShell::isShellRoute('public.news'));
        $this->assertFalse(MemberShell::isSubPage('public.you'));
    }

    // ---------------------------------------------------------------------
    // Web-push opt-in (FIX 1)
    //
    // layouts/dashboard was the ONLY host of the [data-webpush-enable] control
    // and the window.__FEWA_WEBPUSH__ bootstrap, so moving members onto the You
    // shell silently removed every way for them to register a browser push
    // token — no error, no trace. NOTHING asserted that the opt-in exists, which
    // is exactly why it could vanish. These two tests are that assertion.
    // ---------------------------------------------------------------------

    /** The control the JS binds to (resources/js/web-push.js). */
    private const WEBPUSH_BUTTON_MARKER = 'data-webpush-enable';

    /** The config blob resources/js/web-push.js reads. */
    private const WEBPUSH_BOOTSTRAP_MARKER = '__FEWA_WEBPUSH__';

    /**
     * Give the tenant a complete Firebase WEB config, so
     * WebPushConfig::isConfigured() is true. WebPushConfig falls back to
     * config('notifications.fcm.*') when the tenant carries no `fcm.web.*`
     * secret, so setting config is a faithful stand-in for a configured tenant
     * (local NCDA has no web-push config at all, so this case cannot be observed
     * there — it has to be constructed).
     */
    private function configureWebPush(): void
    {
        config([
            'notifications.fcm.project_id' => 'fewaoms-test',
            'notifications.fcm.web.api_key' => 'test-api-key',
            'notifications.fcm.web.auth_domain' => 'fewaoms-test.firebaseapp.com',
            'notifications.fcm.web.messaging_sender_id' => '1234567890',
            'notifications.fcm.web.app_id' => '1:1234567890:web:abcdef',
            'notifications.fcm.web.vapid_key' => 'test-vapid-key',
        ]);
    }

    public function test_you_hub_bootstraps_web_push_when_the_tenant_is_configured(): void
    {
        $this->configureWebPush();

        $response = $this->visit('/you', $this->member());

        $response->assertOk();
        $response->assertSee(self::WEBPUSH_BUTTON_MARKER, false);
        $response->assertSee(self::WEBPUSH_BOOTSTRAP_MARKER, false);
        $response->assertSee(__('notifications.webpush.enable'));

        // The bootstrap must carry the real token-store endpoint, or the opt-in
        // would POST nowhere. @json escapes the slashes, so match the emitted
        // bytes ("...\/dashboard\/web-push\/token"), not the pretty URL.
        $response->assertSee('dashboard\/web-push\/token', false);

        // web-push.js binds a SINGLE [data-webpush-enable] (querySelector), so a
        // second control on the page would be inert. Exactly one.
        $this->assertSame(
            1,
            substr_count($response->getContent(), self::WEBPUSH_BUTTON_MARKER),
            'The web-push opt-in must be rendered exactly once per page.'
        );
    }

    /** An unconfigured tenant ships no button, no config blob — graceful, silent. */
    public function test_web_push_opt_in_is_absent_when_the_tenant_has_no_web_config(): void
    {
        $response = $this->visit('/you', $this->member());

        $response->assertOk();
        $response->assertDontSee(self::WEBPUSH_BUTTON_MARKER, false);
        $response->assertDontSee(self::WEBPUSH_BOOTSTRAP_MARKER, false);
    }

    /**
     * The opt-in was EXTRACTED into a shared component, not RELOCATED: the member
     * pages that did NOT move into the You shell still render on layouts/dashboard
     * (user.business-listing.form, user.ncda-business-listing.form,
     * user.products.index) and must keep the exact opt-in they have today. Fixing
     * the shell by breaking the dark portal shell would just move the regression.
     */
    public function test_web_push_opt_in_still_renders_on_the_dashboard_shell(): void
    {
        $this->configureWebPush();
        $this->enableModule('ncda_business_directory');

        // /you/my-directory-listing → App\Livewire\User\NcdaBusinessListing\Form,
        // which still declares ->layout('layouts.dashboard') on BOTH its branches.
        $response = $this->visit('/you/my-directory-listing', $this->member());

        $response->assertOk();
        $response->assertSee(self::WEBPUSH_BUTTON_MARKER, false);
        $response->assertSee(self::WEBPUSH_BOOTSTRAP_MARKER, false);

        // Sanity: this really is the dark portal shell, not the You shell — i.e.
        // the assertions above are about layouts/dashboard.
        $this->assertStringContainsString('data-dashboard-sidebar', $response->getContent());
    }

    // ---------------------------------------------------------------------
    // Availability Networks tile (FIX 2)
    //
    // AdminNavBuilder's `! $isAdmin` sidebar branch was the ONLY inbound link to
    // user.availability.index in the repo, and the You shell removed that
    // sidebar from every page a member lands on. Availability Networks is live
    // in production (web + mobile), so this restores it as a /you tile — with
    // BOTH of the sidebar's gates intact.
    // ---------------------------------------------------------------------

    /** Turn a module on for the test tenant (app_settings mirror + cache flush). */
    private function enableModule(string $module): void
    {
        $this->tenant->run(function () use ($module): void {
            AppSetting::query()->updateOrCreate(
                ['key' => "modules.{$module}"],
                ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null],
            );
            Settings::flushCache();
        });
    }

    /** An APPROVED (status=active) generic business listing — what makes a member eligible. */
    private function approvedBusinessListing(User $user): void
    {
        $this->tenant->run(function () use ($user): void {
            $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
            $district = District::create([
                'province_id' => $province->id,
                'name_en' => 'Kathmandu',
                'is_active' => true,
            ]);
            $local = LocalLevel::create([
                'district_id' => $district->id,
                'name_en' => 'Kathmandu Metropolitan City',
                'type' => 'metropolitan',
                'is_active' => true,
            ]);

            BusinessListing::factory()->create([
                'user_id' => $user->id,
                'province_id' => $province->id,
                'district_id' => $district->id,
                'local_level_id' => $local->id,
                'status' => 'active',
            ]);
        });
    }

    public function test_availability_tile_is_on_the_hub_and_its_page_renders_the_shell(): void
    {
        $user = $this->member();
        $this->enableModule('availability_networks');
        $this->approvedBusinessListing($user);

        $hub = $this->visit('/you', $user);
        $hub->assertOk();
        $hub->assertSee(__('nav.you.availability'));
        $hub->assertSee('/you/availability', false);

        // ...and the destination itself is a first-class shell sub-page.
        $page = $this->visit('/you/availability', $user);
        $page->assertOk();
        $page->assertSee(self::BOTTOM_NAV_MARKER, false);
        $page->assertSee(self::PAGE_HEADER_MARKER, false);
        $page->assertSee(self::TOAST_ROOT_MARKER, false);   // submit/save confirms via a `notify` toast
        $page->assertDontSee(self::FOOTER_MARKER, false);
        $this->assertStringNotContainsString(
            'data-dashboard-sidebar',
            $page->getContent(),
            '/you/availability must not render the dark admin sidebar.'
        );
    }

    /**
     * MODULE GATE. MenuTree::routeModule('user.availability.index') returned NULL
     * before this change, which would have leaked the tile to every tenant —
     * MemberShortcuts::available() treats a null module as "no gate".
     */
    public function test_availability_tile_is_hidden_when_the_module_is_off(): void
    {
        $user = $this->member();
        $this->approvedBusinessListing($user);   // eligible, but the module is off

        $response = $this->visit('/you', $user);

        $response->assertOk();
        $response->assertDontSee(__('nav.you.availability'));
        $response->assertDontSee('/you/availability', false);

        $this->assertSame(
            'availability_networks',
            \App\Support\Cms\MenuTree::routeModule('user.availability.index'),
            'The Availability route must map to its gating module, or the tile leaks to every tenant.'
        );
    }

    /**
     * ELIGIBILITY GATE — the sidebar's second condition. Without an approved
     * business listing the page can only render its empty state, so the sidebar
     * never linked it; the tile must not either.
     */
    public function test_availability_tile_is_hidden_without_an_approved_business_listing(): void
    {
        $user = $this->member();
        $this->enableModule('availability_networks');   // module on, but no listing

        $response = $this->visit('/you', $user);

        $response->assertOk();
        $response->assertDontSee(__('nav.you.availability'));
    }

    // ---------------------------------------------------------------------
    // Unread-notification count (FIX 3)
    //
    // layouts/dashboard put an unread badge on a bell in its top bar, on every
    // member page. The You shell dropped that bar, and MemberShortcuts hard-coded
    // 'badge' => null — so the count existed NOWHERE in the member web UI.
    // ---------------------------------------------------------------------

    public function test_unread_count_shows_on_the_hub_tile_and_the_sub_page_bell(): void
    {
        $user = $this->member();

        $this->tenant->run(function () use ($user): void {
            Notification::factory()->count(3)->create(['user_id' => $user->id]);
        });

        // Hub: the Notifications tile carries the badge.
        $hub = $this->visit('/you', $user)->assertOk()->getContent();
        $this->assertMatchesRegularExpression(
            '/dashboard\/notifications.*?>\s*3\s*</s',
            $hub,
            'The Notifications shortcut tile did not render the unread badge.'
        );

        // Sub-page: the shell header bell carries it too, so the count is visible
        // from a sub-page and not only from the hub. Assert against the bell
        // element's OWN inner HTML. The sub-page this moved to, /dashboard/invoices,
        // is full of amounts and reference numbers, so a page-wide digit-between-tags
        // regex would match a stray invoice number; scoping to the anchor is both
        // page-independent and more correct (it asserts the badge is on the bell).
        $subPage = $this->visit('/dashboard/invoices', $user)->assertOk()->getContent();
        $bell = $this->unreadBellContent($subPage);
        $this->assertMatchesRegularExpression(
            '/>\s*3\s*</s',
            $bell,
            'The You-shell page-header bell did not render the unread badge.'
        );
    }

    /** No unread notifications → no empty bubble on the bell. */
    public function test_no_unread_badge_is_rendered_when_everything_is_read(): void
    {
        $user = $this->member();

        $subPage = $this->visit('/dashboard/invoices', $user)->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression(
            '/>\s*\d+\s*</s',
            $this->unreadBellContent($subPage),
        );
    }

    /**
     * The inner HTML of the page-header notification bell
     * (components/you/page-header.blade.php: `<a ... data-you-unread-bell ...>`).
     * The count badge, when present, is a nested span INSIDE this anchor — so
     * asserting on this substring proves the number is on the bell, and can never
     * be fooled by an unrelated digit elsewhere on the page (an invoice amount, a
     * ticket id). Fails loudly if the bell isn't there at all.
     */
    private function unreadBellContent(string $html): string
    {
        $this->assertSame(
            1,
            preg_match('/<a[^>]*data-you-unread-bell[^>]*>(.*?)<\/a>/s', $html, $m),
            'The page-header unread bell (data-you-unread-bell) is not on this sub-page.'
        );

        return $m[1];
    }

    // ---------------------------------------------------------------------
    // Private pages must not advertise themselves (FIX 4)
    // ---------------------------------------------------------------------

    public function test_shell_pages_are_noindex_and_emit_no_canonical_or_og_url(): void
    {
        $user = $this->member();

        foreach ($this->shellPaths() as $name => $path) {
            $html = $this->visit($path, $user)->assertOk()->getContent();

            $this->assertStringContainsString('content="noindex,nofollow"', $html, "[{$name}] is not noindex.");
            $this->assertStringNotContainsString('rel="canonical"', $html, "[{$name}] emitted a canonical URL.");
            $this->assertStringNotContainsString('property="og:url"', $html, "[{$name}] emitted og:url.");
            $this->assertStringNotContainsString('rel="alternate"', $html, "[{$name}] emitted hreflang alternates.");
        }
    }

    /** ...while the PUBLIC site keeps its full SEO block. */
    public function test_public_pages_still_emit_canonical_and_open_graph(): void
    {
        $html = $this->visit('/news')->assertOk()->getContent();

        $this->assertStringContainsString('property="og:url"', $html);
        $this->assertStringNotContainsString('content="noindex,nofollow"', $html);
    }
}
