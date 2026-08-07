<?php

namespace Tests\Unit\Sdui;

use App\Models\SduiLayout;
use App\Models\SduiLayoutSection;
use App\Services\Sdui\SduiComposer;
use App\Services\Sdui\SduiVersionGate;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The composer as a formatter of viewer-scoped and feed data.
 *
 * Everything here was previously broken in a way that looked like success:
 * `membership_card` echoed whatever an admin typed into the layout builder,
 * feed cards carried no `action` so they were not tappable, `update_list` rows
 * never got a `kind`, and the nav floor was validated on what an admin *saved*
 * rather than on what we actually *serve* after version filtering.
 */
class SduiComposerViewerTest extends TestCase
{
    use RefreshDatabase;

    private function composer(): SduiComposer
    {
        return new SduiComposer(new SduiVersionGate);
    }

    private function layoutWith(string $tag, array $config = []): SduiLayout
    {
        $l = SduiLayout::create(['key' => 'x', 'name' => 'X', 'status' => 'published', 'version' => 1]);
        SduiLayoutSection::create([
            'layout_id' => $l->id, 'surface' => 'home', 'position' => 0,
            'widget_tag' => $tag, 'config' => $config,
        ]);

        return $l->fresh();
    }

    private function memberViewer(): array
    {
        return [
            'viewer' => [
                'is_authenticated' => true,
                'display_name' => 'Abishek Tiwari',
                'member' => [
                    'member_code' => '013600003',
                    'membership_type' => 'General Member',
                    'is_lifetime' => false,
                    'term_start' => '2026-05-18',
                    'renewal_date' => '2027-05-17',
                    'days_remaining' => 312,
                    'progress' => 0.1452,
                ],
            ],
        ];
    }

    // ── membership_card ──────────────────────────────────────────────────────

    public function test_membership_card_is_filled_from_the_authenticated_viewer(): void
    {
        $layout = $this->layoutWith('membership_card', [
            'renew_label' => 'Renew membership',
            'renew_action' => ['type' => 'route', 'target' => '/membership/renew'],
            // An admin typed this. It must never reach the app.
            'member_name' => 'SOMEONE ELSE',
            'member_code' => 'FAKE-CODE',
        ]);

        $out = $this->composer()->composeHome($layout, $this->memberViewer(), [], '1.4.0');
        $data = $out['sections'][0]['data'];

        $this->assertSame('Abishek Tiwari', $data['member_name']);
        $this->assertSame('013600003', $data['member_code']);
        $this->assertSame('2027-05-17', $data['renewal_date']);
        $this->assertSame(312, $data['days_remaining']);
        $this->assertSame(0.1452, $data['progress']);

        // Only the call-to-action's *target* is editorial. Its label is chrome —
        // `filled_by: app`, identical for every tenant, and the app has it
        // translated. Stripped here even though a legacy config still carries it.
        $this->assertArrayNotHasKey('renew_label', $data);
        $this->assertSame(['type' => 'route', 'target' => '/membership/renew'], $data['renew_action']);
    }

    public function test_membership_card_self_hides_for_a_guest(): void
    {
        $layout = $this->layoutWith('membership_card');

        $out = $this->composer()->composeHome($layout, ['viewer' => ['member' => null]], [], '1.4.0');

        $this->assertSame([], $out['sections']);
    }

    public function test_membership_card_self_hides_for_a_signed_in_non_member(): void
    {
        $layout = $this->layoutWith('membership_card');

        $out = $this->composer()->composeHome(
            $layout,
            ['viewer' => ['is_authenticated' => true, 'display_name' => 'Staff', 'member' => null]],
            [],
            '1.4.0',
        );

        $this->assertSame([], $out['sections']);
    }

    // ── hero_banner viewer greeting ──────────────────────────────────────────

    public function test_hero_banner_is_personalised_with_the_viewer_name(): void
    {
        // `viewer_name` is `filled_by: viewer` — never authored. The composer
        // fills it from the signed-in member so the app greets them by name.
        $layout = $this->layoutWith('hero_banner', ['title' => 'Welcome']);

        $out = $this->composer()->composeHome($layout, $this->memberViewer(), [], '1.4.0');
        $data = $out['sections'][0]['data'];

        $this->assertSame('Welcome', $data['title']);
        $this->assertSame('Abishek Tiwari', $data['viewer_name']);
    }

    public function test_hero_banner_omits_viewer_name_for_a_guest(): void
    {
        // A guest has no display_name; the field must be absent so the app falls
        // back to the bare title rather than rendering "Welcome, ".
        $layout = $this->layoutWith('hero_banner', ['title' => 'Welcome']);

        $out = $this->composer()->composeHome($layout, ['viewer' => []], [], '1.4.0');
        $data = $out['sections'][0]['data'];

        $this->assertSame('Welcome', $data['title']);
        $this->assertArrayNotHasKey('viewer_name', $data);
    }

    // ── feed item shape ──────────────────────────────────────────────────────

    public function test_feed_cards_are_tappable_and_carry_a_kind(): void
    {
        $layout = $this->layoutWith('content_rail', ['title' => 'Latest News', 'source' => 'news']);
        $feed = [
            'viewer' => [],
            'latest_news' => [[
                'title' => 'Federation signs training partnership',
                'slug' => 'federation-signs-training-partnership',
                'published_at' => '2026-07-01',
            ]],
        ];

        $out = $this->composer()->composeHome($layout, $feed, ['cms_pages' => true], '1.4.0');
        $item = $out['sections'][0]['data']['items'][0];

        $this->assertSame(
            ['type' => 'route', 'target' => '/news/federation-signs-training-partnership'],
            $item['action'],
        );
        $this->assertSame('news', $item['kind']);
    }

    public function test_an_item_without_a_slug_has_no_action_rather_than_a_broken_one(): void
    {
        $layout = $this->layoutWith('content_rail', ['title' => 'Notices', 'source' => 'notices']);
        $feed = ['viewer' => [], 'latest_notices' => [['title' => 'No slug here']]];

        $out = $this->composer()->composeHome($layout, $feed, ['cms_pages' => true], '1.4.0');
        $item = $out['sections'][0]['data']['items'][0];

        $this->assertNull($item['action']);
        $this->assertSame('notice', $item['kind']);
    }

    // ── the nav floor, checked on what we SERVE ──────────────────────────────

    public function test_nav_floor_accepts_a_valid_served_nav(): void
    {
        $this->assertTrue($this->composer()->navFloorMet([
            ['id' => 'home'], ['id' => 'training'], ['id' => 'you'],
        ]));
    }

    public function test_nav_floor_rejects_a_version_filtered_nav_that_lost_home(): void
    {
        // The admin saved home + 4 others. Three required a newer app. This is
        // what a 1.4 client would actually be served.
        $this->assertFalse($this->composer()->navFloorMet([
            ['id' => 'training'], ['id' => 'you'],
        ]));
    }

    public function test_nav_floor_rejects_too_few_too_many_and_duplicates(): void
    {
        $c = $this->composer();

        $this->assertFalse($c->navFloorMet([['id' => 'home'], ['id' => 'you']]));
        $this->assertFalse($c->navFloorMet([
            ['id' => 'home'], ['id' => 'a'], ['id' => 'b'], ['id' => 'c'], ['id' => 'd'], ['id' => 'you'],
        ]));
        $this->assertFalse($c->navFloorMet([['id' => 'home'], ['id' => 'home'], ['id' => 'you']]));
    }

    public function test_an_unsatisfiable_floor_is_the_hard_update_signal(): void
    {
        $c = $this->composer();

        $ok = $c->updateVerdict([['id' => 'home'], ['id' => 'training'], ['id' => 'you']]);
        $this->assertFalse($ok['available']);
        $this->assertSame('soft', $ok['type']);

        $broken = $c->updateVerdict([['id' => 'training']], 'https://play.google.com/store/apps/details?id=x');
        $this->assertTrue($broken['available']);
        $this->assertSame('hard', $broken['type']);
        $this->assertSame('https://play.google.com/store/apps/details?id=x', $broken['store_url']);
    }
}
