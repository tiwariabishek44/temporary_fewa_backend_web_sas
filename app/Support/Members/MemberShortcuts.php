<?php

namespace App\Support\Members;

use App\Models\User;
use App\Services\Notifications\NotificationInboxService;
use App\Support\Cms\MenuTree;
use App\Support\Navigation\AdminNavBuilder;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Route;

/**
 * Single source of truth for the signed-in member's "You" shortcuts.
 *
 * Rendered by <x-public.you-shortcuts> (the /you grid) and
 * <x-public.profile-menu> (the desktop navbar dropdown). Each candidate is
 * kept only when its route is registered AND its gating module (if any) is
 * enabled for the tenant — the same gate resources/views/components/public/
 * app-bottom-nav.blade.php uses. ID Card additionally requires that the member
 * actually HOLDS a card; Availability additionally requires an approved business
 * listing. Both express that through their own `eligible` closure.
 *
 * The shortcut destinations are ALSO the sub-pages of the /you app shell
 * (layouts/you.blade.php). App\Support\Members\MemberShell derives that shell's
 * route list from candidates() here, so the grid and the shell cannot drift.
 *
 * ORDER IS THE DECLARED ORDER of candidates(): `id-card` sits at index 0,
 * immediately before `notifications`. That was never the bug. The bug was the
 * FILTER: `id-card` carried `verifiedOnly => true`, i.e. it was gated on the
 * MEMBERSHIP flags (is_member && member.is_active) rather than on whether the
 * member actually holds a card. MembershipDeprovisioningService clears both
 * flags when a term lapses, so a member with a valid issued card silently lost
 * the shortcut. It is now gated on MemberIdCardAccess::canSee() — has-a-card OR
 * verified — a strict superset, so nothing that showed before disappears.
 *
 * @phpstan-type Shortcut array{key:string,route:string,params:array<string,mixed>,icon:string,label:string,badge:?int}
 */
class MemberShortcuts
{
    /**
     * Memoised unread-notification counts, keyed by "<request id>:<user id>".
     *
     * Three surfaces on one page render want this number — the Notifications
     * tile, the navbar profile dropdown and the You shell's page-header bell —
     * and it must cost ONE query, not three. Keying on the current Request
     * instance keeps the memo request-scoped, so a later request in the same PHP
     * process (feature tests, a queue worker, Octane) recomputes instead of
     * serving a stale count.
     *
     * @var array<string, int>
     */
    private static array $unreadMemo = [];

    /**
     * The shortcut destinations, before any gating. THE list — every other view
     * of it (routes(), routeLabels(), and App\Support\Members\MemberShell)
     * derives from this array so the You shell and the shortcut grid can never
     * drift apart.
     *
     * `eligible` is an OPTIONAL per-user predicate for a tile whose module gate
     * alone is not enough to know the page has anything to show.
     *
     * @return array<int, array{key:string,route:string,icon:string,label:string,verifiedOnly:bool,params:array<string,mixed>,eligible:?callable}>
     */
    private static function candidates(): array
    {
        return [
            // NOT verifiedOnly. That gated the tile on the MEMBERSHIP flags, which
            // MembershipDeprovisioningService clears when a term lapses — so a member
            // still holding a valid issued card lost the shortcut. canSee() is
            // has-a-card OR verified, a strict superset: nothing that showed before
            // can disappear, and a card-holder can always reach their card.
            ['key' => 'id-card',       'route' => 'dashboard.id-card',             'icon' => 'id-card',       'label' => __('nav.you.id_card'),       'verifiedOnly' => false, 'params' => [],                   'eligible' => fn (User $u): bool => MemberIdCardAccess::canSee($u)],
            ['key' => 'notifications', 'route' => 'dashboard.notifications.index', 'icon' => 'notifications', 'label' => __('nav.you.notifications'), 'verifiedOnly' => false, 'params' => [],                   'eligible' => null],

            // NO `profile` tile. It used to sit exactly here — immediately after
            // notifications — pointing at the standalone /dashboard/profile page.
            // That page no longer exists as a destination: the profile (hero,
            // membership summary, details form) is rendered by the /you hub ITSELF,
            // so a tile on /you that navigates away from /you to show you /you is
            // a loop. /dashboard/profile survives ONLY as a redirect to /you, so
            // every old link, bookmark and deep link still lands somewhere real.
            //
            // The "You" bottom-nav tab is now labelled "Profile" (nav.bottom.you) —
            // that is the ONE profile entry in the nav. Re-adding a tile here would
            // make two.
            ['key' => 'invoices',      'route' => 'dashboard.invoices.index',      'icon' => 'invoices',      'label' => __('nav.you.invoices'),      'verifiedOnly' => false, 'params' => [],                   'eligible' => null],
            ['key' => 'renew',         'route' => 'dashboard.overview',            'icon' => 'renew',         'label' => __('nav.you.renew'),         'verifiedOnly' => false, 'params' => ['tab' => 'renewal'], 'eligible' => null],
            ['key' => 'support',       'route' => 'dashboard.support.index',       'icon' => 'support',       'label' => __('nav.you.support'),       'verifiedOnly' => false, 'params' => [],                   'eligible' => null],

            // Availability Networks (/you/availability). Before the You shell this
            // page's ONLY inbound link was the dark sidebar's `! $isAdmin` branch
            // (AdminNavBuilder), which members no longer see — leaving a
            // shipped, production-live feature reachable only by typing the URL.
            //
            // Both of the sidebar's gates are preserved exactly:
            //   - module:availability_networks — via available() below, which
            //     reads MenuTree::routeModule('user.availability.index').
            //   - an APPROVED business listing on either directory source —
            //     without one the page can only ever render its empty state, so
            //     the sidebar never linked it. Same rule, same helper.
            ['key' => 'availability',  'route' => 'user.availability.index',       'icon' => 'availability',  'label' => __('nav.you.availability'),  'verifiedOnly' => false, 'params' => [],                   'eligible' => static fn (User $user): bool => AdminNavBuilder::hasApprovedBusinessListing($user->id)],
        ];
    }

    /**
     * Route names of the shortcut destinations, UNGATED (no user, no module
     * check). This is the raw list the You shell keys off — a route stays part
     * of the shell even for a tenant whose module gate hides the tile.
     *
     * @return array<int, string>
     */
    public static function routes(): array
    {
        return array_column(self::candidates(), 'route');
    }

    /**
     * route name => human label, for surfaces that need to name a destination
     * without rendering a tile (e.g. the You shell's sub-page header).
     *
     * @return array<string, string>
     */
    public static function routeLabels(): array
    {
        return array_column(self::candidates(), 'label', 'route');
    }

    /**
     * @return array<int, array{key:string,route:string,params:array<string,mixed>,icon:string,label:string,badge:?int}>
     */
    public static function for(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $member = $user->member;
        $isVerified = (bool) $user->is_member && $member !== null && (bool) $member->is_active;

        $out = [];
        foreach (self::candidates() as $c) {
            if ($c['verifiedOnly'] && ! $isVerified) {
                continue;
            }
            if (! self::available($c['route'])) {
                continue;
            }
            // Per-user predicate — evaluated LAST, i.e. only for a tile whose
            // route + module gate already passed, so an off-module tenant never
            // pays for its (possibly query-backed) check.
            if ($c['eligible'] !== null && ! ($c['eligible'])($user)) {
                continue;
            }

            $out[] = [
                'key' => $c['key'],
                'route' => $c['route'],
                'params' => $c['params'],
                'icon' => $c['icon'],
                'label' => $c['label'],
                // Only the Notifications tile carries a badge today. Resolved
                // through the memoised counter so the grid, the navbar dropdown
                // and the shell page-header bell cost ONE query between them.
                // 0 unread => null, so the tile renders no empty bubble.
                'badge' => $c['key'] === 'notifications'
                    ? (self::unreadNotifications($user) ?: null)
                    : null,
            ];
        }

        return $out;
    }

    /**
     * The member's unread in-app notification count (0 for a guest).
     *
     * Wraps NotificationInboxService — the SAME query the notification feed and
     * the dark portal header have always used — behind a request-scoped memo.
     * Shared by <x-public.you-shortcuts>, <x-public.profile-menu>,
     * <x-you.page-header> and layouts/dashboard.
     */
    public static function unreadNotifications(?User $user): int
    {
        if ($user === null) {
            return 0;
        }

        $key = spl_object_id(request()).':'.$user->id;

        return self::$unreadMemo[$key] ??= app(NotificationInboxService::class)->unreadCount($user);
    }

    /** Route registered AND its gating module (if any) enabled for the tenant. */
    private static function available(string $route): bool
    {
        if (! Route::has($route)) {
            return false;
        }

        $module = MenuTree::routeModule($route);

        return $module === null || Settings::isModuleEnabled($module);
    }
}
