<?php

namespace App\Services\Availability;

use App\Events\Availability\AvailabilityApproved;
use App\Events\Availability\AvailabilityRejected;
use App\Events\Availability\AvailabilitySubmitted;
use App\Models\AdminUser;
use App\Models\AvailabilityAuditLog;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Services\Availability\Exceptions\OwnerNotEligibleException;
use App\Support\Availability\BusinessSourceResolver;
use Illuminate\Support\Facades\DB;

/**
 * Owner-driven entry point for the two-version availability design: every
 * submit/edit writes ONLY into the `pending` JSON slot (never the published
 * `is_available` / `custom_fields` / `is_published` columns — those are
 * moderation's job, in a separate service). One row per
 * (network_id, business_source, business_id): a second submission from the
 * same owner updates the same row rather than creating a duplicate.
 *
 * Caller is responsible for validating `$customFields` (Livewire/API via
 * AvailabilityAnswerValidator::rules()) — this service trusts the inputs and
 * focuses on transactional persistence + audit + event, the same split used
 * by ListingService/FormSubmissionService. It still assembles the stored
 * custom_fields map over the network's defined field keys only (dropping any
 * unknown keys), mirroring FormSubmissionService::submit() lines 44-79.
 */
class AvailabilitySubmissionService
{
    public function submitForOwner(
        AvailabilityNetwork $network,
        int $userId,
        bool $available,
        array $customFields,
    ): AvailabilitySubmission {
        if ($network->status !== 'published') {
            throw new OwnerNotEligibleException('network not accepting submissions');
        }

        $ref = app(BusinessSourceResolver::class)
            ->for($network->business_source)
            ->forUser($userId);

        if ($ref === null) {
            throw new OwnerNotEligibleException('owner has no approved listing on this network\'s business source');
        }

        $submission = DB::transaction(function () use ($network, $userId, $available, $customFields, $ref) {
            $sub = AvailabilitySubmission::updateOrCreate(
                [
                    'network_id' => $network->id,
                    'business_source' => $network->business_source,
                    'business_id' => $ref->id,
                ],
                [
                    'user_id' => $userId,
                    'business_name' => $ref->name,
                    'province_id' => $ref->provinceId,
                    'district_id' => $ref->districtId,
                    'local_level_id' => $ref->localLevelId,
                    'pending' => [
                        'is_available' => $available,
                        'custom_fields' => $this->cleanCustomFields($network, $customFields),
                    ],
                    'status' => 'pending',
                    'submitted_at' => now(),
                ],
            );

            AvailabilityAuditLog::create([
                'network_id' => $network->id,
                'submission_id' => $sub->id,
                'actor_type' => AvailabilityAuditLog::ACTOR_MEMBER,
                'actor_id' => $userId,
                'action' => $sub->wasRecentlyCreated ? AvailabilityAuditLog::ACTION_SUBMIT : AvailabilityAuditLog::ACTION_EDIT,
                'meta' => ['available' => $available],
            ]);

            return $sub;
        });

        AvailabilitySubmitted::dispatch($submission);

        return $submission;
    }

    /**
     * Admin moderation: approve the current `pending` slot, promoting it into
     * the published `is_available` / `custom_fields` columns (the two-version
     * design's only writer for those columns). Idempotent w.r.t. re-approval:
     * calling it again after a further owner edit re-promotes whatever is in
     * `pending` at that time. Clears any prior rejection metadata so the row
     * history isn't ambiguous, mirroring ListingService::approve().
     *
     * Caller has already authorized via the availability moderation
     * permission; this service does not re-check.
     */
    public function approve(AvailabilitySubmission $submission, AdminUser $admin): AvailabilitySubmission
    {
        $result = DB::transaction(function () use ($submission, $admin) {
            $pending = $submission->pending ?? [];

            $submission->is_available = $pending['is_available'] ?? $submission->is_available;
            $submission->custom_fields = $pending['custom_fields'] ?? [];
            $submission->pending = null;
            $submission->status = 'approved';
            $submission->is_published = true;
            $submission->approved_at = now();
            $submission->approved_by = $admin->id;
            $submission->rejected_at = null;
            $submission->rejected_by = null;
            $submission->reject_reason = null;
            $submission->save();

            AvailabilityAuditLog::create([
                'network_id' => $submission->network_id,
                'submission_id' => $submission->id,
                'actor_type' => AvailabilityAuditLog::ACTOR_ADMIN,
                'actor_id' => $admin->id,
                'action' => AvailabilityAuditLog::ACTION_APPROVE,
            ]);

            AvailabilityApproved::dispatch($submission);

            return $submission;
        });

        // Approval changes the published district counts — bust the map's
        // cached aggregate so the public map reflects it immediately
        // instead of waiting out the 5-minute TTL.
        app(AvailabilityMapService::class)->bust($result->network_id);

        return $result;
    }

    /**
     * Admin moderation: reject the current `pending` slot with a reason.
     * Per the two-version design, the published `is_available` /
     * `custom_fields` / `is_published` columns are left untouched (whatever
     * was last approved stays live) and `pending` is kept intact so the
     * owner can see exactly what was rejected before editing it again.
     *
     * Caller has already authorized via the availability moderation
     * permission; this service does not re-check.
     */
    public function reject(AvailabilitySubmission $submission, AdminUser $admin, string $reason): AvailabilitySubmission
    {
        $result = DB::transaction(function () use ($submission, $admin, $reason) {
            $submission->status = 'rejected';
            $submission->reject_reason = $reason;
            $submission->rejected_at = now();
            $submission->rejected_by = $admin->id;
            $submission->save();

            AvailabilityAuditLog::create([
                'network_id' => $submission->network_id,
                'submission_id' => $submission->id,
                'actor_type' => AvailabilityAuditLog::ACTOR_ADMIN,
                'actor_id' => $admin->id,
                'action' => AvailabilityAuditLog::ACTION_REJECT,
                'meta' => ['reason' => $reason],
            ]);

            AvailabilityRejected::dispatch($submission, $reason);

            return $submission;
        });

        // A rejected submission may have been previously approved (edit ->
        // re-moderation flow) — always bust rather than special-casing
        // "was this ever published", since a stale hit is a worse failure
        // mode than an occasional redundant cache miss.
        app(AvailabilityMapService::class)->bust($result->network_id);

        return $result;
    }

    /**
     * Keep only keys that match a field defined on the network; unknown keys
     * from the caller are silently dropped (defense in depth — the
     * validator already scopes the request to defined keys).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function cleanCustomFields(AvailabilityNetwork $network, array $input): array
    {
        $clean = [];

        foreach ($network->fields as $field) {
            if (! array_key_exists($field->key, $input)) {
                continue;
            }

            $clean[$field->key] = $input[$field->key];
        }

        return $clean;
    }
}
