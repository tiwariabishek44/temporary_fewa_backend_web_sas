<?php

namespace App\Services\Sdui;

use App\Models\SduiLayout;
use App\Support\Sdui\SduiManifest;

/**
 * Fills a layout's keyword lists with this tenant's live data.
 *
 * The composer is a pure formatter: it never queries. Everything it needs about
 * the viewer arrives in `HomeFeedService::build()['data']['viewer']`.
 */
class SduiComposer
{
    private const FEED_SOURCE_KEY = [
        'news' => 'latest_news',
        'notices' => 'latest_notices',
        'events' => 'upcoming_events',
    ];

    private const SOURCE_MODULE = [
        'news' => 'cms_pages',
        'notices' => 'cms_pages',
        'events' => 'events',
    ];

    /** Route prefix per feed source, so a card is tappable. */
    private const SOURCE_ROUTE = [
        'news' => '/news',
        'notices' => '/notices',
        'events' => '/events',
    ];

    /** `kind` badge on an update_list row. */
    private const SOURCE_KIND = [
        'news' => 'news',
        'notices' => 'notice',
        'events' => 'event',
    ];

    private const NAV_MODULE = [
        'training' => 'training',
        'business' => 'business_directory',
        'loans' => 'loans',
        'events' => 'events',
    ];

    private const FEED_WIDGETS = ['content_rail', 'update_list'];

    /** Widgets whose data is inherently per-authenticated-user. */
    private const VIEWER_WIDGETS = ['membership_card'];

    /** The bottom nav is meaningless without these, whatever the payload says. */
    private const REQUIRED_NAV_TABS = ['home', 'you'];

    private const MIN_NAV_TABS = 3;

    private const MAX_NAV_TABS = 5;

    private readonly SduiManifest $manifest;

    public function __construct(private readonly SduiVersionGate $gate, ?SduiManifest $manifest = null)
    {
        $this->manifest = $manifest ?? new SduiManifest;
    }

    /**
     * @param  array<string, mixed>  $homeFeed  HomeFeedService::build()['data']
     * @param  array<string, bool>  $modulesEnabled
     * @return array<string, mixed>
     */
    public function composeHome(SduiLayout $layout, array $homeFeed, array $modulesEnabled, string $appVersion): array
    {
        $sections = [];
        $viewer = is_array($homeFeed['viewer'] ?? null) ? $homeFeed['viewer'] : [];

        foreach ($layout->sections as $section) {
            $tag = $section->widget_tag;
            $config = $section->config ?? [];

            if (! $this->gate->widgetAllowed($tag, $appVersion)) {
                continue;
            }

            if (in_array($tag, self::FEED_WIDGETS, true)) {
                $source = $config['source'] ?? null;
                $module = self::SOURCE_MODULE[$source] ?? null;
                if ($module !== null && ($modulesEnabled[$module] ?? true) === false) {
                    continue; // module disabled
                }

                $items = $this->mapItems($homeFeed[self::FEED_SOURCE_KEY[$source] ?? ''] ?? [], (string) $source);
                if ($items === []) {
                    continue; // self-hide empty feed widget
                }

                // No `title`. The heading is chrome — identical for every tenant
                // showing the same feed — so the app owns it and localises it.
                // We send the `source` keyword instead. Labels never travel; the
                // nav has worked this way since Phase 1b.
                $sections[] = ['widget' => $tag, 'data' => [
                    'source' => (string) $source,
                    'see_all_action' => $config['see_all_action'] ?? null,
                    'items' => $items,
                ]];

                continue;
            }

            if (in_array($tag, self::VIEWER_WIDGETS, true)) {
                $data = $this->mapMembershipCard($viewer, $config);
                if ($data === null) {
                    continue; // guest, or a signed-in user who is not a member
                }

                $sections[] = ['widget' => $tag, 'data' => $this->manifest->withoutAppOwnedFields($tag, $data)];

                continue;
            }

            // Editorial widgets the admin genuinely authors: hero_banner,
            // info_card, marquee, shortcuts. Passthrough is correct for their
            // prose — but not for their chrome. `shortcuts.title`,
            // `info_card.action_label` and friends are `filled_by: app`: the same
            // string for every tenant, and the app has them translated already.
            // Legacy configs still carry the keys, so strip from the manifest.
            $data = $this->manifest->withoutAppOwnedFields($tag, $config);

            // The hero_banner greeting is personalised from the authenticated
            // viewer: the app renders "<title>, <viewer_name>" so a seeded
            // "Welcome" reads "Welcome, Test Member". `viewer_name` is
            // `filled_by: viewer` — never authored — so it is injected here, and
            // omitted entirely for a guest (no display_name) so the app falls
            // back to the bare title.
            if ($tag === 'hero_banner') {
                $displayName = $viewer['display_name'] ?? null;
                if (is_string($displayName) && $displayName !== '') {
                    $data['viewer_name'] = $displayName;
                }
            }

            $sections[] = ['widget' => $tag, 'data' => $data];
        }

        return [
            'screen' => 'home',
            'layout' => $layout->key,
            'version' => $layout->version,
            'update' => ['available' => false, 'type' => 'soft', 'store_url' => null],
            'sections' => $sections,
        ];
    }

    /**
     * @param  array<string, bool>  $modulesEnabled
     * @return array<string, mixed>
     */
    public function composeNav(SduiLayout $layout, array $modulesEnabled, string $appVersion): array
    {
        $tabs = [];

        foreach ($layout->navItems as $nav) {
            $tag = $nav->tab_id;

            if (! $this->gate->navAllowed($tag, $appVersion)) {
                continue;
            }

            $module = self::NAV_MODULE[$tag] ?? null;
            if ($module !== null && ($modulesEnabled[$module] ?? true) === false) {
                continue;
            }

            $tabs[] = ['id' => $tag, 'label' => $nav->label ?? ucfirst($tag)];
        }

        return ['tabs' => $tabs];
    }

    /**
     * Does the *served* nav satisfy the floor?
     *
     * `LayoutBuilder::save()` validates the floor against the full vocabulary at
     * authoring time. What we serve is a **version-filtered, module-filtered
     * subset** of that. So an admin can save a valid five-tab nav, three of those
     * tabs can require a newer app, and a 1.4 client is handed two tabs with no
     * `home`. The floor must therefore be re-checked on what is actually served.
     *
     * When it cannot be met, degrading further is wrong — that is the hard-update
     * signal. See [updateVerdict].
     *
     * @param  array<int, array<string, mixed>>  $tabs
     */
    public function navFloorMet(array $tabs): bool
    {
        $ids = array_column($tabs, 'id');

        if (count($ids) !== count(array_unique($ids))) {
            return false;
        }

        if (count($ids) < self::MIN_NAV_TABS || count($ids) > self::MAX_NAV_TABS) {
            return false;
        }

        foreach (self::REQUIRED_NAV_TABS as $required) {
            if (! in_array($required, $ids, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The app-level update verdict.
     *
     * Two conditions, and only the second is derivable here:
     *   - soft: a newer app exists, nothing is broken. A dismissible nudge.
     *   - hard: this build cannot render its tenant's composition. Block.
     *
     * The app has implemented both for weeks (`sdui_screen_view.dart`) and has
     * never been handed a `true`, because this block was hardcoded to
     * `['available' => false]`.
     *
     * @param  array<int, array<string, mixed>>  $navTabs  the SERVED tabs, post-filter
     * @return array<string, mixed>
     */
    public function updateVerdict(array $navTabs, ?string $storeUrl = null): array
    {
        if (! $this->navFloorMet($navTabs)) {
            return ['available' => true, 'type' => 'hard', 'store_url' => $storeUrl];
        }

        return ['available' => false, 'type' => 'soft', 'store_url' => null];
    }

    /**
     * `membership_card` is the one widget an admin cannot author. Its identity
     * fields come from the authenticated viewer; only the call-to-action is
     * editorial. Returns null when there is no member to render.
     *
     * @param  array<string, mixed>  $viewer  HomeFeedService viewer block
     * @param  array<string, mixed>  $config  admin-authored layout config
     * @return array<string, mixed>|null
     */
    private function mapMembershipCard(array $viewer, array $config): ?array
    {
        $member = is_array($viewer['member'] ?? null) ? $viewer['member'] : null;

        if ($member === null) {
            return null;
        }

        return [
            'member_name' => $viewer['display_name'] ?? '',
            'membership_type' => $member['membership_type'] ?? null,
            'member_code' => $member['member_code'] ?? null,
            'renewal_date' => $member['renewal_date'] ?? null,
            'days_remaining' => $member['days_remaining'] ?? null,
            'progress' => $member['progress'] ?? null,
            // Editorial, and only these two.
            'renew_label' => $config['renew_label'] ?? null,
            'renew_action' => $config['renew_action'] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function mapItems(array $items, string $source): array
    {
        $routePrefix = self::SOURCE_ROUTE[$source] ?? null;
        $kind = self::SOURCE_KIND[$source] ?? null;

        return array_values(array_map(static function (array $it) use ($routePrefix, $kind): array {
            $slug = $it['slug'] ?? null;

            return [
                'title' => $it['title'] ?? $it['title_en'] ?? '',
                'meta' => $it['published_at'] ?? $it['date'] ?? null,
                'image_url' => $it['image_url'] ?? $it['cover_url'] ?? $it['hero_url'] ?? null,
                // content_rail reads `action`; without it feed cards were dead.
                'action' => ($routePrefix !== null && is_string($slug) && $slug !== '')
                    ? ['type' => 'route', 'target' => "{$routePrefix}/{$slug}"]
                    : null,
                // update_list reads `kind`; it was never populated.
                'kind' => $kind,
            ];
        }, $items));
    }
}
