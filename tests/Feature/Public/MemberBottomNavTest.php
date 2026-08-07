<?php

namespace Tests\Feature\Public;

use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Members\MemberIdCardAccess;
use App\Support\Settings\Settings;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The shared app bottom nav (resources/views/components/public/app-bottom-nav)
 * gains member-portal items for authenticated members:
 *   - ID Card  → dashboard.id-card,
 *   - Notifications → the notices/notifications feed.
 *
 * THE ID-CARD GATE. It used to be the `is-verified` prop alone — the MEMBERSHIP
 * predicate (is_member && member.is_active). MembershipDeprovisioningService
 * clears both flags when a term lapses, so a member holding a valid issued card
 * lost the tab; and members created outside the two onboarding paths that set
 * is_member never got it at all. The gate is now OR'd with
 * MemberIdCardAccess::canSee() (has-a-card OR verified) — a strict SUPERSET, so
 * every case that showed the tab before still shows it, while a tenant with no ID
 * cards at all still shows nothing to a non-verified user.
 *
 * The bar must also stay flush/app-like (hidden on desktop) as before.
 */
class MemberBottomNavTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);

        if (! Sector::where('key', 'cooperative')->exists()) {
            (new SectorSeeder)->run();
        }

        $sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'member-bottomnav',
            'name' => 'Member Bottom Nav',
            'slug' => 'member-bottomnav',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $sector->id,
            'status' => 'active',
        ]);
        $this->tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $this->tenant->save();

        tenancy()->initialize($this->tenant);
        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function render(array $props): string
    {
        // The component reads auth('web') for the card gate; the memo behind it
        // lives in the container, which persists across renders inside one test.
        MemberIdCardAccess::flush();

        $attrs = collect($props)
            ->map(fn ($v, $k) => is_bool($v)
                ? ($v ? ":{$k}=\"true\"" : ":{$k}=\"false\"")
                : "{$k}=\"{$v}\"")
            ->implode(' ');

        return Blade::render("<x-public.app-bottom-nav hide-at=\"md\" :show-you=\"true\" {$attrs} />");
    }

    /** A generated, member-visible, current card for $member. */
    private function issue(Member $member, array $attrs = []): IdCardIssue
    {
        $template = IdCardTemplate::factory()->create();

        return IdCardIssue::factory()->for($template, 'template')->create(array_merge([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'visible_to_member' => true,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'issued_at' => now(),
        ], $attrs));
    }

    public function test_id_card_item_present_for_verified_member(): void
    {
        $html = $this->render([
            'is-authed' => true,
            'is-verified' => true,
        ]);

        $this->assertStringContainsString(
            'href="'.e(route('dashboard.id-card')).'"',
            $html,
            'verified member must see the ID Card item',
        );
        $this->assertStringContainsString(__('nav.bottom.id_card'), $html);
    }

    public function test_id_card_item_absent_for_non_verified_user(): void
    {
        $html = $this->render([
            'is-authed' => true,
            'is-verified' => false,
        ]);

        $this->assertStringNotContainsString(
            'href="'.e(route('dashboard.id-card')).'"',
            $html,
            'non-verified user must NOT see the ID Card item',
        );
    }

    public function test_id_card_item_absent_for_guest(): void
    {
        $html = $this->render([
            'is-authed' => false,
            'is-verified' => false,
        ]);

        $this->assertStringNotContainsString(
            'href="'.e(route('dashboard.id-card')).'"',
            $html,
            'guests must NOT see the ID Card item',
        );
    }

    public function test_notifications_item_present_for_authed_member(): void
    {
        $html = $this->render([
            'is-authed' => true,
            'is-verified' => true,
        ]);

        $this->assertStringContainsString(__('nav.bottom.notifications'), $html);
    }

    public function test_bar_hidden_on_desktop_md_breakpoint(): void
    {
        $html = $this->render([
            'is-authed' => true,
            'is-verified' => true,
        ]);

        // App-like: the nav element carries the md:hidden breakpoint class so it
        // never shows on desktop (where the sidebar takes over).
        $this->assertStringContainsString('md:hidden', $html);
    }

    // ────────────────────────────────────────────────────────────────────────
    // The has-a-card gate (the regression this change fixes)
    // ────────────────────────────────────────────────────────────────────────

    /**
     * A lapsed member: is_member = false, member.is_active = false — exactly what
     * MembershipDeprovisioningService leaves behind — but still holding a valid,
     * un-revoked, member-visible card. The caller therefore passes is-verified
     * FALSE, and the tab must appear anyway.
     */
    public function test_id_card_item_present_for_card_holder_whose_is_member_flag_is_false(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);
        $this->issue($member);

        $this->actingAs($user, 'web');

        $html = $this->render([
            'is-authed' => true,
            'is-verified' => false,
        ]);

        $this->assertStringContainsString(
            'href="'.e(route('dashboard.id-card')).'"',
            $html,
            'a member holding a valid card must keep the ID Card tab even with lapsed membership flags',
        );
    }

    public function test_id_card_item_absent_for_authed_user_with_no_card_and_no_verification(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);

        $this->actingAs($user, 'web');

        $html = $this->render([
            'is-authed' => true,
            'is-verified' => false,
        ]);

        // A tenant that has never issued a card shows nothing to a non-verified user.
        $this->assertStringNotContainsString(
            'href="'.e(route('dashboard.id-card')).'"',
            $html,
            'no card and no verification must NOT show the ID Card tab',
        );
    }

    public function test_revoked_card_does_not_bring_back_the_id_card_item(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);
        $this->issue($member, ['revoked_at' => now()]);

        $this->actingAs($user, 'web');

        $html = $this->render([
            'is-authed' => true,
            'is-verified' => false,
        ]);

        $this->assertStringNotContainsString(
            'href="'.e(route('dashboard.id-card')).'"',
            $html,
            'a revoked card must not unlock the ID Card tab',
        );
    }
}
