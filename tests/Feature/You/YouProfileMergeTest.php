<?php

namespace Tests\Feature\You;

use App\Models\Domain;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Members\MemberShortcuts;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * The profile was folded INTO /you.
 *
 * Three things had to become true together, and each is asserted on a SPECIFIC
 * marker rather than on "a page rendered" — every one of these would stay green
 * under a generic assertion while the feature was silently gone:
 *
 *   1. The profile UI renders ON /you (hero + details form), not on its own page.
 *   2. The standalone Profile tile — which sat immediately after Notifications in
 *      the shortcut grid — is REMOVED. Asserted on data-you-shortcut="profile"
 *      being absent, NOT on the word "Profile" being absent: the bottom-nav tab is
 *      now LABELLED "Profile", so a text assertion would prove nothing.
 *   3. /dashboard/profile still resolves — as a redirect to /you, never a 404.
 *      A dozen callers still reference the route by name.
 *
 * Plus the rename (nav.bottom.you): the tab reads "Profile" in BOTH locales, and
 * there is EXACTLY ONE profile entry in the nav — not zero, not two.
 *
 * All HTTP: Livewire::test() renders only the fragment and runs no route
 * middleware, so it can prove none of this.
 */
class YouProfileMergeTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    private string $host = 'you-merge-test.example';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);

        $this->tenant = $this->createTestTenant('youmerge');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => $this->host,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    private function member(): User
    {
        return $this->tenant->run(function (): User {
            $user = User::factory()->create(['is_member' => true]);
            Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

            return $user->fresh();
        });
    }

    // ----------------------------------------------------- (1) profile ON /you ---

    public function test_the_profile_renders_inside_the_you_page(): void
    {
        $html = $this->actingAs($this->member(), 'web')
            ->get("http://{$this->host}/you")
            ->assertOk()
            ->getContent();

        // The editable hero (avatar + cover, each with its own cropper).
        $this->assertStringContainsString('data-member-hero', $html);
        $this->assertStringContainsString('data-hero-edit-avatar', $html);
        $this->assertStringContainsString('data-hero-edit-cover', $html);

        // The account-details form, on the page rather than behind a link to one.
        $this->assertStringContainsString('data-you-profile-details', $html);
        $this->assertStringContainsString(e(__('profile.details.summary')), $html);
    }

    /**
     * The cropper is Alpine (x-data + x-teleport) AND Phosphor (ph ph-*), and
     * layouts/you ships NEITHER of its own — Alpine arrives only because Livewire
     * injects it on a response that rendered a component, and the icon font only
     * because public-head is included with phosphor => true. If either stops being
     * true the uploader renders and silently does nothing, with no error anywhere.
     * This is the assertion that catches that.
     */
    public function test_the_you_shell_actually_loads_alpine_and_phosphor_for_the_cropper(): void
    {
        $html = $this->actingAs($this->member(), 'web')
            ->get("http://{$this->host}/you")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            'x-data="imageCropper(',
            $html,
            'The cropper did not render — the hero is not in editable mode.'
        );

        // A rendered Livewire component on the response. This is what makes Alpine
        // reach the page at all: Livewire 3 bundles Alpine inside livewire.js and
        // auto-injects it on any response that rendered a component. Without a
        // component here, x-data above is inert markup and the uploader does
        // nothing — with no console error to tell anyone.
        $this->assertStringContainsString('wire:id', $html, 'No Livewire component rendered on /you.');
        $this->assertMatchesRegularExpression(
            '#/livewire/livewire(\.min)?\.js#',
            $html,
            'Livewire\'s script bundle (which carries Alpine) is not on the page, so the cropper is inert.'
        );

        // Phosphor: the cropper's trigger and modal are `ph ph-*` glyphs, and
        // layouts/you only gets the webfont because public-head is included with
        // phosphor => true.
        $this->assertStringContainsString(
            '@phosphor-icons/web',
            $html,
            'The Phosphor icon font is not loaded, so the cropper trigger renders an empty glyph.'
        );
    }

    // ------------------------------------------- (2) the Profile tile is gone ---

    public function test_the_standalone_profile_shortcut_beside_notices_is_gone(): void
    {
        $html = $this->actingAs($this->member(), 'web')
            ->get("http://{$this->host}/you")
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(
            'data-you-shortcut="profile"',
            $html,
            'The standalone Profile tile is still in the shortcut grid.'
        );

        // Control: the grid itself still renders, and its neighbour survives — so
        // the assertion above is not passing merely because the grid disappeared.
        $this->assertStringContainsString('data-you-shortcut="notifications"', $html);
    }

    public function test_the_profile_shortcut_is_gone_from_the_ssot_itself(): void
    {
        $this->tenant->run(function (): void {
            $this->assertNotContains(
                'dashboard.profile.index',
                MemberShortcuts::routes(),
                'MemberShortcuts still declares the profile tile; the grid and the '
                .'desktop navbar dropdown both read this list.'
            );
        });
    }

    /** /you must not link back to a page that only redirects to /you. */
    public function test_the_you_page_contains_no_link_to_the_old_profile_page(): void
    {
        $html = $this->actingAs($this->member(), 'web')
            ->get("http://{$this->host}/you")
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('/dashboard/profile', $html);
    }

    // ------------------------------------- (3) the old route still resolves ---

    public function test_dashboard_profile_redirects_and_does_not_404(): void
    {
        $this->actingAs($this->member(), 'web')
            ->get("http://{$this->host}/dashboard/profile")
            ->assertRedirect("http://{$this->host}/you");
    }

    public function test_dashboard_redirects_and_does_not_404(): void
    {
        $this->actingAs($this->member(), 'web')
            ->get("http://{$this->host}/dashboard")
            ->assertRedirect("http://{$this->host}/you");
    }

    /**
     * The route NAMES must keep resolving. A dozen views call route('dashboard') /
     * route('dashboard.profile.index') — RegistrationWizard, the login redirect,
     * eSewa's failure path, errors/403, the ID-card page, both business-listing
     * "blocked" screens, the member dashboard tabs. Dropping either name turns
     * every one of those into a RouteNotFoundException.
     */
    public function test_both_legacy_route_names_still_resolve(): void
    {
        $this->tenant->run(function (): void {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has('dashboard'));
            $this->assertTrue(\Illuminate\Support\Facades\Route::has('dashboard.profile.index'));
            $this->assertNotSame('', route('dashboard.profile.index'));
        });
    }

    // ------------------------------------------------ (4) the rename (Task D) ---

    public function test_the_you_tab_is_labelled_profile_in_english(): void
    {
        $html = $this->actingAs($this->member(), 'web')
            ->get("http://{$this->host}/you?lang=en")
            ->assertOk()
            ->getContent();

        $label = $this->youTabLabel($html);

        $this->assertSame('Profile', $label);
        $this->assertNotSame('You', $label);
    }

    public function test_the_you_tab_is_labelled_profile_in_nepali_too(): void
    {
        $html = $this->actingAs($this->member(), 'web')
            ->get("http://{$this->host}/you?lang=ne")
            ->assertOk()
            ->getContent();

        $label = $this->youTabLabel($html);

        // Deliberately the English word in the Nepali locale — the owner asked for
        // "Profile" in both. तपाईं ("you") must be gone from the tab.
        $this->assertSame('Profile', $label);
        $this->assertNotSame('तपाईं', $label);
    }

    /**
     * EXACTLY ONE profile entry in the nav — the collision this restructure could
     * easily have got wrong in either direction: the Profile TILE was removed and
     * the You TAB was renamed to "Profile" in the same change, so the end state
     * must be one, not zero (both gone) and not two (tile kept + tab renamed).
     */
    public function test_there_is_exactly_one_profile_entry_in_the_nav(): void
    {
        $html = $this->actingAs($this->member(), 'web')
            ->get("http://{$this->host}/you?lang=en")
            ->assertOk()
            ->getContent();

        // The bottom bar's You tab, now labelled "Profile".
        $this->assertSame(
            1,
            preg_match_all('/<span class="mobile-bottom-nav__label">Profile<\/span>/', $html),
            'Expected exactly one "Profile" label in the bottom nav.'
        );

        // ...and no second one in the shortcut grid / navbar dropdown.
        $this->assertSame(
            0,
            preg_match_all('/data-you-shortcut="profile"/', $html),
            'A second Profile entry survives in the shortcut grid or the navbar dropdown.'
        );
    }

    /**
     * The bottom bar's "You" tab label, as actually emitted.
     *
     * The You tab is rendered AFTER the $tabs loop in
     * components/public/app-bottom-nav.blade.php, so it is the last label in the
     * bar. Reading the emitted bytes (rather than asserting __('nav.bottom.you')
     * appears somewhere) is the point: it proves what a member actually sees, and
     * it cannot pass on an incidental "Profile" elsewhere on the page.
     */
    private function youTabLabel(string $html): string
    {
        $found = preg_match_all(
            '/<span class="mobile-bottom-nav__label">([^<]*)<\/span>/',
            $html,
            $matches
        );

        $this->assertGreaterThan(0, $found, 'The bottom nav rendered no tab labels at all.');

        return trim(html_entity_decode((string) end($matches[1]), ENT_QUOTES, 'UTF-8'));
    }
}
