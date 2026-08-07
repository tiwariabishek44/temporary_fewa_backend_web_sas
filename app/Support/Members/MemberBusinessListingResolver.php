<?php

namespace App\Support\Members;

use App\Models\BusinessListing;
use App\Models\NcdaBusinessListing;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Route;

/**
 * Resolve the business listing to surface on a member's PUBLIC profile
 * (resources/views/public/members/show.blade.php) across BOTH directory
 * modules, and the public URL to link it to.
 *
 * Why this class exists: the member profile resolved the listing straight off
 * `$member->user?->businessListing` — the LEGACY `business_directory` module —
 * with zero handling for `ncda_business_directory`, the NCDA-only fork that has
 * its own `ncda_business_listings` table, its own model and its own public
 * route. NCDA is about to uninstall the legacy module (it runs the fork), which
 * would have silently dropped the business link and business card from every
 * NCDA member profile. Centralising the resolution here (instead of inline
 * Blade) means the precedence rule is stated once, is unit-testable, and the
 * eager-load in PublicMemberShowController cannot drift from it.
 *
 * Precedence — the fork WINS when it is enabled:
 *
 *   - fork enabled  → resolve from `ncda_business_listings` ONLY, link to
 *     `public.ncda-business-directory.show`. If the tenant somehow has both
 *     modules on (NCDA's state today, pre-uninstall), the fork is the
 *     NCDA-specific, mobile-app-backing one, so it is the single source of
 *     truth and the legacy row is ignored — one card, not two.
 *   - fork disabled → resolve from `business_listings`, exactly as before this
 *     class existed. This deliberately does NOT gate the lookup on the legacy
 *     module: with NEITHER module installed the old view still rendered the card
 *     (plain text, no link) off a leftover row, and the ~12 tenants on the
 *     legacy module must keep byte-identical behaviour. Only the LINK is
 *     module-gated, as it always was.
 *
 * The link is emitted only when the owning module is enabled AND its route is
 * registered; otherwise the caller renders the business name as plain text —
 * the pre-existing behaviour, preserved for both modules.
 */
final class MemberBusinessListingResolver
{
    public const FORK_MODULE = 'ncda_business_directory';

    public const LEGACY_MODULE = 'business_directory';

    private const FORK_ROUTE = 'public.ncda-business-directory.show';

    private const LEGACY_ROUTE = 'public.business-directory.show';

    /** True when this tenant's member profiles are backed by the NCDA fork. */
    public static function usesFork(): bool
    {
        return Settings::isModuleEnabled(self::FORK_MODULE);
    }

    /**
     * The User relation the profile should eager-load — kept here so
     * PublicMemberShowController's `with()` and resolve() can never disagree
     * (and so a non-fork tenant never touches the fork's table).
     */
    public static function relation(): string
    {
        return self::usesFork() ? 'ncdaBusinessListing' : 'businessListing';
    }

    /**
     * The member's ACTIVE listing, or null when there is nothing to show.
     *
     * @return BusinessListing|NcdaBusinessListing|null
     */
    public static function listingFor(?User $user): ?object
    {
        if ($user === null) {
            return null;
        }

        /** @var BusinessListing|NcdaBusinessListing|null $listing */
        $listing = self::usesFork()
            ? $user->ncdaBusinessListing
            : $user->businessListing;

        return $listing !== null && $listing->isActive() ? $listing : null;
    }

    /**
     * Public URL for a resolved listing, or null when the owning module is off
     * or its route is not registered — in which case the caller shows the
     * business name as plain, unlinked text.
     */
    public static function urlFor(?object $listing): ?string
    {
        if ($listing === null) {
            return null;
        }

        [$module, $route] = $listing instanceof NcdaBusinessListing
            ? [self::FORK_MODULE, self::FORK_ROUTE]
            : [self::LEGACY_MODULE, self::LEGACY_ROUTE];

        if (! Settings::isModuleEnabled($module) || ! Route::has($route)) {
            return null;
        }

        return route($route, $listing);
    }
}
