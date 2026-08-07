<?php

namespace App\Services\NcdaBusinessDirectory;

use App\Models\BusinessListing;
use App\Models\BusinessListingFieldValue;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\NcdaBusinessListingFieldValue;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Copies a member's LEGACY `business_listings` row into the NCDA fork's
 * `ncda_business_listings` table.
 *
 * ## Why this exists
 *
 * NCDA ran BOTH directory modules at once for months (see the docblock of
 * App\Support\Members\MemberBusinessListingResolver, and the `exclude_tenants`
 * note at config/modules.php:87). Members who applied through the legacy
 * surface have their row in `business_listings`. The NCDA mobile app and the
 * NCDA public directory read `ncda_business_listings` ONLY
 * (MyNcdaBusinessListingController::currentListing(), routes
 * `/api/v1/me/directory-listing` + `/api/v1/directory`). One row in the wrong
 * table therefore produces BOTH reported symptoms at once:
 *
 *   - "my business" reports `listing: null` → the app renders "not applied",
 *     even for an owner whose listing was approved long ago;
 *   - the directory list never contains the member's own business.
 *
 * Adoption is the repair: after it runs, the member owns a real fork row and
 * every fork-backed surface (app, directory, admin moderation) sees it.
 *
 * ## Guarantees
 *
 * - **Idempotent.** A user who already owns a fork row is returned untouched;
 *   the `unique(user_id)` constraint on `ncda_business_listings` is never
 *   violated. Safe to re-run, and safe to call on every write.
 * - **Non-destructive.** The legacy row is NOT deleted or mutated. If anything
 *   about the copy is wrong, the source of truth is still sitting there.
 * - **Transactional.** Listing + field values land together or not at all.
 *
 * ## What is NOT carried over
 *
 * - Audit-log history. `ncda_business_directory_audit_logs` has a fixed action
 *   enum with no "adopted" member; inventing one would need its own migration
 *   and the history is still readable on the legacy row.
 * - Field values whose definition key has no counterpart in the fork's
 *   definition table (mapping is by `key`, not by id — the two tables number
 *   their definitions independently). In practice the fork seeds the same key
 *   set, so this only drops values for admin-added custom fields that exist on
 *   one side only. Retired keys (`address_line`, `details_en`) are likewise
 *   dropped, which is intended.
 */
final class LegacyListingAdopter
{
    /**
     * Adopt the user's legacy listing into the fork table.
     *
     * Returns the user's fork listing — the pre-existing one if they already
     * had it (no copy performed), the freshly adopted one otherwise, or null
     * when the user has no legacy row to adopt either.
     */
    public static function adoptFor(User $user): ?NcdaBusinessListing
    {
        $existing = NcdaBusinessListing::query()->where('user_id', $user->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $legacy = BusinessListing::query()->where('user_id', $user->id)->first();
        if ($legacy === null) {
            return null;
        }

        return self::adopt($legacy);
    }

    /**
     * Copy one legacy row into the fork table.
     *
     * Idempotent on `user_id`: if the owner already has a fork listing it is
     * returned as-is and nothing is written.
     */
    public static function adopt(BusinessListing $legacy): NcdaBusinessListing
    {
        return DB::transaction(function () use ($legacy): NcdaBusinessListing {
            $existing = NcdaBusinessListing::query()->where('user_id', $legacy->user_id)->first();
            if ($existing !== null) {
                return $existing;
            }

            $adopted = NcdaBusinessListing::create([
                'user_id' => $legacy->user_id,
                'business_name' => $legacy->business_name,
                'slug' => self::availableSlug($legacy->slug),
                'phone_primary' => $legacy->phone_primary,
                'category_id' => self::mapCategoryId($legacy),
                'province_id' => $legacy->province_id,
                'district_id' => $legacy->district_id,
                'local_level_id' => $legacy->local_level_id,
                'gps_lat' => $legacy->gps_lat,
                'gps_lng' => $legacy->gps_lng,
                // Image paths are plain `public` disk paths — the files stay
                // exactly where they are, both tables just point at them.
                'banner_path' => $legacy->banner_path,
                'profile_image_path' => $legacy->profile_image_path,
                // Moderation state carries over verbatim. This is the whole
                // point: an APPROVED legacy listing must read as approved
                // through the fork, not fall back to `pending` (which would
                // re-hide it from the directory and re-open a moderation task
                // an admin already actioned).
                'status' => $legacy->status,
                'submitted_at' => $legacy->submitted_at,
                'approved_at' => $legacy->approved_at,
                'approved_by' => $legacy->approved_by,
                'rejected_at' => $legacy->rejected_at,
                'rejected_by' => $legacy->rejected_by,
                'reject_reason' => $legacy->reject_reason,
                'unlisted_at' => $legacy->unlisted_at,
                'unlisted_by' => $legacy->unlisted_by,
                'unlist_reason' => $legacy->unlist_reason,
            ]);

            self::copyFieldValues($legacy, $adopted);

            return $adopted->fresh(['fieldValues.definition']) ?? $adopted;
        });
    }

    /**
     * The fork table has `unique(slug)`. A slug free in the legacy table can
     * already be taken in the fork table (e.g. the member re-applied through
     * the app under the same business name), so suffix until it is free rather
     * than letting the INSERT throw.
     */
    private static function availableSlug(string $slug): string
    {
        $candidate = $slug;
        $suffix = 2;

        while (NcdaBusinessListing::query()->where('slug', $candidate)->exists()) {
            $candidate = $slug.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Categories are per-module tables with independent ids, so map by `slug`
     * (the stable natural key both seeders share). An unmapped category
     * degrades to null — `ncda_business_listings.category_id` is nullable and a
     * wrong category is worse than none.
     */
    private static function mapCategoryId(BusinessListing $legacy): ?int
    {
        $legacySlug = $legacy->category?->slug;
        if ($legacySlug === null) {
            return null;
        }

        return NcdaBusinessCategory::query()->where('slug', $legacySlug)->value('id');
    }

    /**
     * Copy EAV values across, translating legacy definition ids → fork
     * definition ids via the shared `key`. Values whose key has no fork
     * counterpart (including the retired `address_line` / `details_en`) are
     * dropped.
     */
    private static function copyFieldValues(BusinessListing $legacy, NcdaBusinessListing $adopted): void
    {
        $forkIdByKey = NcdaBusinessListingFieldDefinition::query()
            ->pluck('id', 'key');

        $legacyValues = BusinessListingFieldValue::query()
            ->with('definition')
            ->where('listing_id', $legacy->id)
            ->get();

        foreach ($legacyValues as $value) {
            $key = $value->definition?->key;
            if ($key === null || ! $forkIdByKey->has($key)) {
                continue;
            }

            NcdaBusinessListingFieldValue::updateOrCreate(
                [
                    'listing_id' => $adopted->id,
                    'field_definition_id' => (int) $forkIdByKey->get($key),
                ],
                [
                    'value_text' => $value->value_text,
                    'value_number' => $value->value_number,
                    'value_image_path' => $value->value_image_path,
                ],
            );
        }
    }
}
