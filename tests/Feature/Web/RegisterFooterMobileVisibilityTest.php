<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Models\MembershipType;
use App\Models\User;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The big multi-column marketing footer is suppressed BELOW lg on the two
 * registration routes — the wizard (register.show) and its completion screen
 * (register.submitted). On a phone those are focused, app-like states that
 * already own the bottom edge with the wizard's sticky Back/Continue bar, so a
 * browsing-oriented footer under them only makes the page feel endless and
 * competes with the CTA. From lg up there is room for it, and it returns intact.
 *
 * Blade renders server-side and cannot see the viewport, so the suppression is a
 * CSS visibility wrapper (`hidden lg:block`), NOT an @if — the footer is still
 * SERVED on those routes. These are HTTP smoke tests on purpose: Livewire::test()
 * renders only the component fragment and can never prove anything about the
 * layout (CLAUDE.md rule #10).
 */
class RegisterFooterMobileVisibilityTest extends TestCase
{
    use RefreshDatabase;

    /** The <footer> of the public visitor site (components/public/footer.blade.php). */
    private const FOOTER_MARKER = 'data-public-footer';

    /**
     * That footer wrapped in the hide-below-lg wrapper. Pinning the wrapper AND the
     * footer TOGETHER is the point: asserting the bare class string would pass on any
     * page that happens to use `hidden lg:block` anywhere, and asserting the footer
     * alone would stay green if the wrapper were reverted (CLAUDE.md rule #11).
     */
    private const HIDDEN_FOOTER_PATTERN = '/<div class="hidden lg:block">\s*<footer[^>]*\b'.self::FOOTER_MARKER.'\b/';

    protected function setUp(): void
    {
        parent::setUp();

        // No real tenant/domain is registered here, so the tenancy identification
        // middleware would 404 every route. Drop it and let the requests resolve on
        // the already-active default (tenant) connection, exactly as the sibling
        // RegisterSubmittedLandingTest does.
        $this->withoutMiddleware([
            InitializeTenancyByDomainOrSubdomain::class,
            PreventAccessFromCentralDomains::class,
        ]);

        // The registration + public pages sit behind `module:cms_pages`; the gate
        // itself is not what this test is about.
        AppSetting::query()->updateOrCreate(['key' => 'modules.cms_pages'], ['value_bool' => true]);
        Settings::flushCache();
    }

    public function test_register_wizard_serves_the_footer_but_hides_it_below_lg(): void
    {
        MembershipType::factory()->create(['is_active' => true]);

        $response = $this->get(route('register.show'));
        $response->assertOk();

        // Still SERVED — desktop (lg+) is unchanged.
        $response->assertSee(self::FOOTER_MARKER, false);

        // ...but wrapped so it never paints on a phone.
        $this->assertMatchesRegularExpression(
            self::HIDDEN_FOOTER_PATTERN,
            $response->getContent(),
            'The registration wizard must wrap the public footer in `hidden lg:block`.'
        );
    }

    public function test_registration_completed_screen_serves_the_footer_but_hides_it_below_lg(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($user, 'web')->get(route('register.submitted'));
        $response->assertOk();

        $response->assertSee(self::FOOTER_MARKER, false);

        $this->assertMatchesRegularExpression(
            self::HIDDEN_FOOTER_PATTERN,
            $response->getContent(),
            'The registration completion screen must wrap the public footer in `hidden lg:block`.'
        );
    }

    /**
     * NEGATIVE CONTROL. Without this, hiding the footer site-wide would leave every
     * other test in the suite green. An ordinary browsing page (the public members
     * directory) on the same public layout must keep the footer at EVERY viewport —
     * present, and NOT inside the hide-below-lg wrapper.
     */
    public function test_ordinary_public_page_keeps_the_footer_visible_at_every_viewport(): void
    {
        $response = $this->get(route('public.members'));
        $response->assertOk();

        $response->assertSee(self::FOOTER_MARKER, false);

        $this->assertDoesNotMatchRegularExpression(
            self::HIDDEN_FOOTER_PATTERN,
            $response->getContent(),
            'An ordinary public page must NOT carry the hide-below-lg footer wrapper.'
        );
    }

    /**
     * SECOND NEGATIVE CONTROL, tighter. /login is the wizard's own neighbour — same
     * `module:cms_pages` + `guest:web` group, same public layout — so it differs from
     * /register in nothing but the route NAME. It pins the suppression to the route
     * allowlist: widen the allowlist to the group (or key it off the layout) and this
     * fails, where a distant-page control alone might not.
     */
    public function test_sibling_login_page_in_the_same_route_group_keeps_its_footer(): void
    {
        $response = $this->get(route('login'));
        $response->assertOk();

        $response->assertSee(self::FOOTER_MARKER, false);

        $this->assertDoesNotMatchRegularExpression(
            self::HIDDEN_FOOTER_PATTERN,
            $response->getContent(),
            'The login page shares the wizard route group — it must NOT inherit the hide-below-lg wrapper.'
        );
    }
}
