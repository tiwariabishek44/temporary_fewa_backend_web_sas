<?php

namespace App\Support\Availability;

use App\Models\AvailabilityAuditLog;
use App\Models\AvailabilitySubmission;
use App\Services\Availability\AvailabilityMapService;
use Illuminate\Support\Facades\DB;

/**
 * Shared body for the "business unlisted -> unpublish its availability" and
 * "business deleted -> scrub its availability" listeners
 * (UnpublishAvailabilityOnBusinessUnlisted / ...OnNcdaBusinessUnlisted /
 * ScrubAvailabilityOnBusinessDeleted / ...OnNcdaBusinessDeleted). Kept as a
 * trait rather than a base class so each listener stays its own small
 * auto-discoverable class (distinct `handle(SpecificEvent $event)`
 * signatures per event, per the Phase 0/1 lesson that a single class
 * handling multiple event types confuses Laravel's auto-discovery).
 */
trait UnpublishesAvailabilityForBusiness
{
    /**
     * Unpublish every currently-published availability submission for the
     * given (business_source, business_id) pair and write a system
     * `unpublish` audit row per affected submission.
     *
     * After the loop, busts every report cache (district-counts, coverage,
     * funnel) for every affected network (a business can have submissions
     * across multiple networks) via AvailabilityMapService::bust() so the
     * public map/list and admin reports reflect the removal immediately
     * instead of waiting out the cache TTL — mirrors deleteAvailabilityFor
     * below.
     */
    private function unpublishAvailabilityFor(string $sourceKey, int $businessId): void
    {
        $affectedNetworkIds = DB::transaction(function () use ($sourceKey, $businessId): array {
            $affectedNetworkIds = [];

            AvailabilitySubmission::query()
                ->where('business_source', $sourceKey)
                ->where('business_id', $businessId)
                ->where('is_published', true)
                ->get()
                ->each(function (AvailabilitySubmission $submission) use (&$affectedNetworkIds): void {
                    $affectedNetworkIds[$submission->network_id] = true;

                    $submission->update(['is_published' => false]);

                    AvailabilityAuditLog::create([
                        'network_id' => $submission->network_id,
                        'submission_id' => $submission->id,
                        'actor_type' => AvailabilityAuditLog::ACTOR_SYSTEM,
                        'actor_id' => null,
                        'action' => AvailabilityAuditLog::ACTION_UNPUBLISH,
                        'meta' => ['reason' => 'business_unlisted'],
                    ]);
                });

            return $affectedNetworkIds;
        });

        foreach (array_keys($affectedNetworkIds) as $networkId) {
            app(AvailabilityMapService::class)->bust($networkId);
        }
    }

    /**
     * Hard-delete every availability submission for the given
     * (business_source, business_id) pair, writing a system `scrubbed` audit
     * row for each BEFORE the submission itself is removed (the audit trail
     * must survive the row it describes). Used when the underlying business
     * listing is itself hard-deleted (unlike unlisting, there is no listing
     * left to relist back to, so unpublishing isn't enough — the submission
     * has no owner to point at anymore).
     *
     * After the loop, busts every report cache (district-counts, coverage,
     * funnel) for every affected network via AvailabilityMapService::bust()
     * so the public map/list and admin reports reflect the removal
     * immediately instead of waiting out the cache TTL.
     */
    private function deleteAvailabilityFor(string $sourceKey, int $businessId): void
    {
        $affectedNetworkIds = DB::transaction(function () use ($sourceKey, $businessId): array {
            $affectedNetworkIds = [];

            AvailabilitySubmission::query()
                ->where('business_source', $sourceKey)
                ->where('business_id', $businessId)
                ->get()
                ->each(function (AvailabilitySubmission $submission) use (&$affectedNetworkIds): void {
                    $affectedNetworkIds[$submission->network_id] = true;

                    AvailabilityAuditLog::create([
                        'network_id' => $submission->network_id,
                        'submission_id' => $submission->id,
                        'actor_type' => AvailabilityAuditLog::ACTOR_SYSTEM,
                        'actor_id' => null,
                        'action' => AvailabilityAuditLog::ACTION_SCRUBBED,
                        'meta' => ['reason' => 'business_deleted'],
                    ]);

                    $submission->delete();
                });

            return $affectedNetworkIds;
        });

        foreach (array_keys($affectedNetworkIds) as $networkId) {
            app(AvailabilityMapService::class)->bust($networkId);
        }
    }
}
