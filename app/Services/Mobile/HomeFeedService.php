<?php

namespace App\Services\Mobile;

use App\Models\BoardMember;
use App\Models\User;
use App\Services\Notifications\NotificationInboxService;
use App\Services\PublicSite\EventBoard;
use App\Services\PublicSite\Newsroom;
use App\Services\PublicSite\NoticeBoard;
use App\Services\PublicSite\PressRoom;
use App\Support\Cache\TenantCache;
use App\Support\Content\HomePageRepository;
use App\Support\Media\MediaResolver;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HomeFeedService
{
    private const CACHE_TTL_SECONDS = 300;

    private const PREVIEW_LIMIT = 3;

    private const EVENTS_PREVIEW_LIMIT = 5;

    public function __construct(
        private readonly Newsroom $newsroom,
        private readonly NoticeBoard $noticeBoard,
        private readonly EventBoard $eventBoard,
        private readonly PressRoom $pressRoom,
        private readonly NotificationInboxService $inbox,
    ) {}

    /**
     * @return array{data: array<string, mixed>, meta: array<string, mixed>, etag: string}
     */
    public function build(string $locale, ?User $viewer): array
    {
        $isMember = (bool) ($viewer?->is_member ?? false);
        $guestAccess = Settings::guestAccessFlags();

        $sharedBody = $this->buildSharedBody($locale, $isMember);

        $viewerBlock = $this->buildViewer($viewer, $locale);

        $sections = $this->filterForAudience($sharedBody['sections'], $viewer, $guestAccess);

        $modulesEnabled = $this->moduleMap();
        $navigation = $this->buildNavigation($modulesEnabled, $viewer, $guestAccess);

        $data = [
            'viewer' => $viewerBlock,
            'hero' => $sections['hero'],
            'who_we_are' => $sections['who_we_are'],
            'president_message' => $sections['president_message'],
            'vision' => $sections['vision'],
            'upcoming_events' => $sections['upcoming_events'],
            'latest_news' => $sections['latest_news'],
            'latest_notices' => $sections['latest_notices'],
            'latest_press_releases' => $sections['latest_press_releases'],
            'board_members' => $sections['board_members'],
            'navigation' => $navigation,
        ];

        // Sub-Orgs SP1 Phase A (Task 9): $sharedBody['version'] already
        // carries the suborg dimension transitively via versionHash(), but
        // the id is included here explicitly too -- the mobile client keys
        // its local cache on this ETag, and two different suborg visibility
        // sets must never collide on the same value even if versionHash()'s
        // internals change later.
        $etag = 'W/"'.sha1($sharedBody['version'].'|'.$locale.'|'.($isMember ? 'm' : 'g').'|'.($viewer ? $viewer->id : 0).'|'.(current_sub_org()?->id ?? 'master')).'"';

        return [
            'data' => $data,
            'meta' => [
                'locale' => $locale,
                'modules_enabled' => $modulesEnabled,
                'guest_access' => $guestAccess,
                'generated_at' => now()->toIso8601String(),
                'cache_ttl_seconds' => self::CACHE_TTL_SECONDS,
            ],
            'etag' => $etag,
        ];
    }

    /**
     * @return array{sections: array<string, mixed>, version: string}
     */
    private function buildSharedBody(string $locale, bool $includeMembersOnly): array
    {
        $version = $this->versionHash();

        // Sub-Orgs SP1 Phase A (Task 9, closing a Task 8 review gap): the
        // underlying Newsroom/NoticeBoard reads are already suborg-scoped
        // (Tasks 6-8's global scope), but this outer cache key was not --
        // a suborg viewer could be served the master's (or a sibling's)
        // cached home-feed sections. Null (no active suborg) produces an
        // identical cache VALUE under a new key (one-time cold cache on
        // deploy); no key collision is possible.
        $cacheKey = sprintf(
            'app.home.v1:%s:%s:%s:%s',
            $locale,
            $includeMembersOnly ? 'm' : 'p',
            current_sub_org()?->id ?? 'master',
            $version
        );

        $sections = TenantCache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($locale, $includeMembersOnly): array {
            return [
                'hero' => $this->safely('hero', fn () => $this->buildHero($locale)),
                'who_we_are' => $this->safely('who_we_are', fn () => $this->buildWhoWeAre($locale)),
                'president_message' => $this->safely('president_message', fn () => $this->buildPresident($locale)),
                'vision' => $this->safely('vision', fn () => $this->buildVision($locale)),
                'upcoming_events' => $this->safely('upcoming_events', fn () => $this->buildEvents($locale, $includeMembersOnly)),
                'latest_news' => $this->safely('latest_news', fn () => $this->buildNews($locale)),
                'latest_notices' => $this->safely('latest_notices', fn () => $this->buildNotices($locale)),
                'latest_press_releases' => $this->safely('latest_press_releases', fn () => $this->buildPressReleases($locale)),
                'board_members' => $this->safely('board_members', fn () => $this->buildBoardMembers($locale)),
            ];
        });

        return ['sections' => $sections, 'version' => $version];
    }

    private function buildHero(string $locale): ?array
    {
        if (! Settings::isModuleEnabled('cms_pages')) {
            return null;
        }

        $page = HomePageRepository::forApi($locale);

        if (! $page) {
            return null;
        }

        return $page['banner'] ?? null;
    }

    private function buildWhoWeAre(string $locale): ?array
    {
        if (! Settings::isModuleEnabled('cms_pages')) {
            return null;
        }

        $page = HomePageRepository::forApi($locale);

        return $page['who_we_are'] ?? null;
    }

    private function buildPresident(string $locale): ?array
    {
        if (! Settings::isModuleEnabled('cms_pages')) {
            return null;
        }

        $page = HomePageRepository::forApi($locale);

        return $page['president'] ?? null;
    }

    private function buildVision(string $locale): ?array
    {
        if (! Settings::isModuleEnabled('cms_pages')) {
            return null;
        }

        $page = HomePageRepository::forApi($locale);

        $block = $page['vision'] ?? null;
        if (! \is_array($block)) {
            return null;
        }

        $vision = filled($block['vision'] ?? null) ? $block['vision'] : null;
        $mission = filled($block['mission'] ?? null) ? $block['mission'] : null;
        $objectives = filled($block['objectives'] ?? null) ? $block['objectives'] : null;

        if ($vision === null && $mission === null && $objectives === null) {
            return null;
        }

        return [
            'vision' => $vision,
            'mission' => $mission,
            'objectives' => $objectives,
        ];
    }

    private function buildEvents(string $locale, bool $includeMembersOnly): ?array
    {
        if (! Settings::isModuleEnabled('events')) {
            return null;
        }

        return $this->eventBoard->listUpcoming(
            locale: $locale,
            limit: self::EVENTS_PREVIEW_LIMIT,
            includeMembersOnly: $includeMembersOnly,
        );
    }

    private function buildNews(string $locale): ?array
    {
        if (! Settings::isModuleEnabled('cms_pages')) {
            return null;
        }

        return $this->newsroom->listLatest(locale: $locale, limit: self::PREVIEW_LIMIT);
    }

    private function buildNotices(string $locale): ?array
    {
        if (! Settings::isModuleEnabled('cms_pages')) {
            return null;
        }

        return $this->noticeBoard->listLatest(locale: $locale, limit: self::PREVIEW_LIMIT);
    }

    private function buildPressReleases(string $locale): ?array
    {
        if (! Settings::isModuleEnabled('press_releases')) {
            return null;
        }

        return $this->pressRoom->listLatest(locale: $locale, limit: self::PREVIEW_LIMIT);
    }

    private function buildBoardMembers(string $locale): ?array
    {
        if (! Settings::isModuleEnabled('board_members')) {
            return null;
        }

        return BoardMember::query()
            ->where('publish_status', 'published')
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderByDesc('published_at')
            ->get()
            ->map(function (BoardMember $member) use ($locale): array {
                return [
                    'id' => $member->id,
                    'full_name' => $locale === 'ne' && $member->full_name_ne ? $member->full_name_ne : $member->full_name_en,
                    'role_title' => $locale === 'ne' && $member->role_title_ne ? $member->role_title_ne : $member->role_title_en,
                    // Null (not the beer placeholder) when no real photo — the
                    // client renders initials from full_name.
                    'photo_url' => $member->photo_path ? MediaResolver::url($member->photo_path) : null,
                    'order_index' => $member->order_index,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $sections
     * @param  array<string, bool>  $guestAccess
     * @return array<string, mixed>
     */
    private function filterForAudience(array $sections, ?User $viewer, array $guestAccess): array
    {
        if ($viewer) {
            return $sections;
        }

        if (! Settings::isGuestBrowsingEnabled()) {
            return [
                'hero' => $sections['hero'] ?? null,
                'who_we_are' => null,
                'president_message' => null,
                'vision' => null,
                'upcoming_events' => null,
                'latest_news' => null,
                'latest_notices' => null,
                'latest_press_releases' => null,
                'board_members' => null,
            ];
        }

        return [
            'hero' => $sections['hero'] ?? null,
            'who_we_are' => ($guestAccess['about'] ?? false) ? ($sections['who_we_are'] ?? null) : null,
            'president_message' => ($guestAccess['about'] ?? false) ? ($sections['president_message'] ?? null) : null,
            'vision' => ($guestAccess['about'] ?? false) ? ($sections['vision'] ?? null) : null,
            'upcoming_events' => ($guestAccess['events'] ?? false) ? ($sections['upcoming_events'] ?? null) : null,
            'latest_news' => ($guestAccess['news'] ?? false) ? ($sections['latest_news'] ?? null) : null,
            'latest_notices' => ($guestAccess['notices'] ?? false) ? ($sections['latest_notices'] ?? null) : null,
            'latest_press_releases' => ($guestAccess['press_releases'] ?? false) ? ($sections['latest_press_releases'] ?? null) : null,
            'board_members' => ($guestAccess['board_members'] ?? false) ? ($sections['board_members'] ?? null) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildViewer(?User $viewer, string $locale = 'en'): array
    {
        if (! $viewer) {
            return [
                'is_authenticated' => false,
                'user_type' => 'guest',
                'display_name' => null,
                'avatar_url' => null,
                'can_apply_for_membership' => false,
                'unread_notifications_count' => 0,
                'member' => null,
            ];
        }

        return [
            'is_authenticated' => true,
            'user_type' => $viewer->userType(),
            'display_name' => $viewer->name,
            'avatar_url' => null,
            'can_apply_for_membership' => $viewer->canApplyForMembership(),
            'unread_notifications_count' => $this->safely(
                'unread_notifications_count',
                fn () => $this->inbox->unreadCount($viewer),
                fallback: 0,
            ),
            'member' => $this->safely('member', fn () => $this->buildMemberBlock($viewer, $locale)),
        ];
    }

    /**
     * The viewer's membership term.
     *
     * `membership_card` is the one SDUI widget whose data is inherently
     * per-authenticated-user — `member_name`, `member_code`, `renewal_date`,
     * `days_remaining`. It cannot be authored by an admin. `SduiComposer` used to
     * echo whatever JSON somebody typed into the layout builder, because this
     * block did not exist and the composer had nothing to read.
     *
     * Additive: existing consumers of `viewer` are unaffected. Returns null for a
     * signed-in user who is not a member, so the composer can self-hide the card.
     *
     * @return array<string, mixed>|null
     */
    private function buildMemberBlock(User $viewer, string $locale): ?array
    {
        $member = $viewer->member;

        if ($member === null) {
            return null;
        }

        $term = $member->currentMembershipTerm;
        $type = $term?->membershipType ?? $member->membershipType;

        $isLifetime = (bool) ($term?->is_lifetime ?? false);
        $end = $term?->term_end;
        $start = $term?->term_start;

        $daysRemaining = null;
        $progress = null;

        if (! $isLifetime && $end !== null) {
            $daysRemaining = max(0, (int) now()->startOfDay()->diffInDays($end->copy()->startOfDay(), false));

            if ($start !== null) {
                $total = (int) $start->diffInDays($end);
                // Fraction of the term already elapsed, clamped — the app draws it
                // as a progress bar, so it must never fall outside [0, 1].
                $progress = $total > 0
                    ? round(min(1.0, max(0.0, 1 - ($daysRemaining / $total))), 4)
                    : 1.0;
            }
        }

        return [
            'member_code' => $member->member_code,
            'membership_type' => $type
                ? ($locale === 'ne' ? ($type->name_ne ?: $type->name_en) : $type->name_en)
                : null,
            'is_lifetime' => $isLifetime,
            'term_start' => $start?->toDateString(),
            'renewal_date' => $end?->toDateString(),
            'days_remaining' => $daysRemaining,
            'progress' => $progress,
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function moduleMap(): array
    {
        return Settings::enabledModules();
    }

    /**
     * Tell the client which home-level navigation entries it can expose.
     * Gates each entry by module-enabled AND (authenticated OR guest-access).
     *
     * @param  array<string, bool>  $modules
     * @param  array<string, bool>  $guestAccess
     * @return array<string, bool>
     */
    private function buildNavigation(array $modules, ?User $viewer, array $guestAccess): array
    {
        $authed = (bool) $viewer;
        $guestEnabled = Settings::isGuestBrowsingEnabled();

        $gate = function (string $module, string $guestKey) use ($modules, $authed, $guestEnabled, $guestAccess): bool {
            $moduleEnabled = $modules[$module] ?? true;
            if (! $moduleEnabled) {
                return false;
            }
            if ($authed) {
                return true;
            }

            return $guestEnabled && (bool) ($guestAccess[$guestKey] ?? false);
        };

        return [
            'news' => $gate('cms_pages', 'news'),
            'notices' => $gate('cms_pages', 'notices'),
            'events' => $gate('events', 'events'),
            'press_releases' => $gate('press_releases', 'press_releases'),
            'board_members' => $gate('board_members', 'board_members'),
            'founding_members' => $gate('founding_members', 'founding_members'),
            'media_gallery' => $gate('media_gallery', 'media_gallery'),
            'downloads' => $gate('downloads', 'downloads'),
            'fund_raiser' => $gate('fund_raiser', 'fund_raiser'),
            'members_directory' => $gate('cms_pages', 'members_directory'),
            'about' => $gate('cms_pages', 'about'),
            'contact' => $gate('cms_pages', 'contact'),
            'vision' => $gate('board_members', 'vision'),
        ];
    }

    /**
     * Cheap aggregate "latest edit" marker across tables that feed the home
     * payload. Keeps the cache key tight and invalidates on any admin write.
     *
     * Kept very short so admin edits (including banner swaps) reach the
     * mobile client within a few seconds.
     */
    private function versionHash(): string
    {
        // Sub-Orgs SP1 Phase A (Task 9): the raw max() queries below scan
        // whole tables and can't reflect per-suborg visibility on their own,
        // so both the memoization key AND the hashed payload carry the
        // active suborg id -- a suborg and master (or two suborgs) can share
        // an identical "latest edit" timestamp yet must never collide on the
        // same cached version string, or one would be served the other's
        // cached home-feed sections via buildSharedBody()'s cache key above.
        // Null (no active suborg) reduces to 'master', identical to before.
        $subOrgId = current_sub_org()?->id ?? 'master';

        return TenantCache::remember("app.home.v1:version:{$subOrgId}", 5, function () use ($subOrgId): string {
            $max = static function (string $table, string $column = 'updated_at'): ?int {
                try {
                    $value = DB::table($table)->max($column);

                    return $value ? (int) strtotime((string) $value) : null;
                } catch (Throwable) {
                    return null;
                }
            };

            $parts = [
                $max('home_pages'),
                $max('news'),
                $max('notices'),
                $max('events'),
                $max('press_releases'),
                $max('board_members'),
                $max('app_settings'),
                // Sub-Orgs SP1 Phase B (Task 21): these 6 tables carry
                // newly-scoped content (Tasks 16-19) that also flows into --
                // or could flow into -- the home feed. Without them here, an
                // admin edit to e.g. a Download would not bust this version
                // string until the next natural cache expiry (TTL-bounded
                // staleness, not a suborg leak -- the per-request Eloquent
                // scope on each model still gates correctly regardless of
                // this hash). Keep this list in sync whenever a new
                // BelongsToSubOrg model is added to the feed's ingredients.
                $max('activities'),
                $max('media_albums'),
                $max('downloads'),
                $max('banners'),
                $max('announcement_banners'),
                $max('ad_banners'),
                $subOrgId,
            ];

            return substr(sha1(implode('|', array_map(fn ($p) => (string) $p, $parts))), 0, 12);
        });
    }

    /**
     * Run a section builder and degrade gracefully on failure. A broken
     * sub-repository should never take down the whole home payload.
     */
    private function safely(string $label, callable $fn, mixed $fallback = null): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            Log::warning('HomeFeedService section failed', [
                'section' => $label,
                'error' => $e->getMessage(),
            ]);

            return $fallback;
        }
    }
}
