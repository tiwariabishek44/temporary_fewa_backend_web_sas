<?php

namespace App\Services\Medicines;

use App\Events\Medicines\MedicineClaimApproved;
use App\Events\Medicines\MedicineClaimRejected;
use App\Events\Medicines\MedicineClaimRevoked;
use App\Events\Medicines\MedicineClaimSubmitted;
use App\Models\AdminUser;
use App\Models\Medicine;
use App\Models\MedicineCatalogAuditLog;
use App\Models\MedicineClaim;
use App\Services\Medicines\Exceptions\CapabilityDeniedException;
use App\Support\Availability\BusinessRef;
use App\Support\Medicines\MedicineCapability;
use Illuminate\Support\Facades\DB;

/**
 * Medicine Catalog v2 §6.3/§6.4 — the SUPPLY claim: "this business SELLS Lukast
 * 4mg".
 *
 * Same moderation skeleton as everything else in the repo (owner submits →
 * pending → service approves/rejects → audit row on EVERY transition → event →
 * listener notifies), with ONE difference: moderation is Settings-driven per
 * business category (§7.2). A category configured `instant` auto-approves on
 * submit and never enters the queue; `queue` parks the row as `pending`.
 *
 * Owner side gated by MedicineClaimPolicy (ownership); admin side by
 * `admin.permission:medicines.moderate` on the route.
 */
final class MedicineClaimService
{
    public function __construct(private readonly CapabilityResolver $capabilities) {}

    /**
     * Owner-driven claim (or re-claim). The unique index is on the (medicine,
     * business) pair, so re-claiming after a rejection or an unclaim UPDATES the
     * same row rather than piling up duplicates — which is also what makes the
     * spec's "medicine claim uniqueness per business" true at the DB, not just by
     * convention.
     *
     * @param  array{is_available?: bool, own_price_npr?: float|string|null, own_price_tier_id?: int|null}  $attributes
     *
     * @throws CapabilityDeniedException
     */
    public function claim(BusinessRef $business, Medicine $medicine, array $attributes = []): MedicineClaim
    {
        if (! $this->capabilities->allows($business, MedicineCapability::CLAIM_MEDICINES)) {
            throw CapabilityDeniedException::for(MedicineCapability::CLAIM_MEDICINES);
        }

        $autoApprove = $this->capabilities->autoApproves($business, MedicineCapability::CLAIM_MEDICINES);

        $claim = DB::transaction(function () use ($business, $medicine, $attributes, $autoApprove): MedicineClaim {
            $claim = MedicineClaim::query()->updateOrCreate(
                [
                    'medicine_id' => $medicine->id,
                    'business_listing_id' => $business->id,
                    'business_source' => $business->source,
                ],
                [
                    'user_id' => $business->userId,
                    'business_name' => $business->name,
                    'is_available' => (bool) ($attributes['is_available'] ?? true),
                    'own_price_npr' => $attributes['own_price_npr'] ?? null,
                    'own_price_tier_id' => $attributes['own_price_tier_id'] ?? null,
                    'status' => $autoApprove
                        ? MedicineClaim::STATUS_APPROVED
                        : MedicineClaim::STATUS_PENDING,
                    'submitted_at' => now(),
                    'approved_at' => $autoApprove ? now() : null,
                    'approved_by' => null,
                    'rejected_at' => null,
                    'rejected_by' => null,
                    'reject_reason' => null,
                    'revoked_at' => null,
                    'revoked_by' => null,
                    'revoke_reason' => null,
                ],
            );

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM,
                $claim->id,
                $claim->wasRecentlyCreated
                    ? MedicineCatalogAuditLog::ACTION_SUBMITTED
                    : MedicineCatalogAuditLog::ACTION_EDITED,
                MedicineCatalogAuditLog::ACTOR_MEMBER,
                $business->userId,
                ['medicine_id' => $medicine->id, 'business_source' => $business->source],
            );

            if ($autoApprove) {
                MedicineCatalogAuditLog::record(
                    MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM,
                    $claim->id,
                    MedicineCatalogAuditLog::ACTION_APPROVED,
                    MedicineCatalogAuditLog::ACTOR_SYSTEM,
                    null,
                    ['auto' => true, 'reason' => 'settings: instant for '.$business->categorySlug],
                );
            }

            return $claim->fresh();
        });

        $autoApprove
            ? MedicineClaimApproved::dispatch($claim)
            : MedicineClaimSubmitted::dispatch($claim);

        return $claim;
    }

    /**
     * Owner-driven edit of price / availability on an existing claim.
     *
     * An APPROVED claim stays approved: toggling "out of stock" or nudging a
     * price must not knock a live supplier back into the moderation queue — the
     * supply relationship is what was approved, not the number. A pending or
     * rejected claim re-enters the queue (or auto-approves), mirroring
     * ProductListingService::updateByOwner().
     *
     * @param  array{is_available?: bool, own_price_npr?: float|string|null, own_price_tier_id?: int|null}  $attributes
     */
    public function updateByOwner(MedicineClaim $claim, array $attributes): MedicineClaim
    {
        $business = $claim->businessRef();

        if ($business === null) {
            throw CapabilityDeniedException::noBusiness();
        }

        if (! $this->capabilities->allows($business, MedicineCapability::CLAIM_MEDICINES)) {
            throw CapabilityDeniedException::for(MedicineCapability::CLAIM_MEDICINES);
        }

        $wasApproved = $claim->isApproved();
        $autoApprove = $this->capabilities->autoApproves($business, MedicineCapability::CLAIM_MEDICINES);

        $fresh = DB::transaction(function () use ($claim, $attributes, $wasApproved, $autoApprove, $business): MedicineClaim {
            $payload = [];

            foreach (['is_available', 'own_price_npr', 'own_price_tier_id'] as $field) {
                if (array_key_exists($field, $attributes)) {
                    $payload[$field] = $attributes[$field];
                }
            }

            if (! $wasApproved) {
                $payload += [
                    'status' => $autoApprove
                        ? MedicineClaim::STATUS_APPROVED
                        : MedicineClaim::STATUS_PENDING,
                    'submitted_at' => now(),
                    'approved_at' => $autoApprove ? now() : null,
                    'rejected_at' => null,
                    'rejected_by' => null,
                    'reject_reason' => null,
                ];
            }

            $claim->update($payload);

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM,
                $claim->id,
                MedicineCatalogAuditLog::ACTION_EDITED,
                MedicineCatalogAuditLog::ACTOR_MEMBER,
                $business->userId,
                ['fields' => array_keys($payload)],
            );

            return $claim->fresh();
        });

        if (! $wasApproved) {
            $autoApprove
                ? MedicineClaimApproved::dispatch($fresh)
                : MedicineClaimSubmitted::dispatch($fresh);
        }

        return $fresh;
    }

    /**
     * Owner-driven unclaim — "I no longer sell this".
     *
     * Hard-deletes the row rather than parking it in a terminal state, because
     * the (medicine, business) unique index must stay free for a future re-claim.
     * The audit row survives the delete (it is keyed by id, not by FK), so the
     * history of the claim is not lost with it.
     */
    public function unclaim(MedicineClaim $claim): void
    {
        DB::transaction(function () use ($claim): void {
            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM,
                $claim->id,
                MedicineCatalogAuditLog::ACTION_UNCLAIMED,
                MedicineCatalogAuditLog::ACTOR_MEMBER,
                $claim->user_id,
                [
                    'medicine_id' => $claim->medicine_id,
                    'business_listing_id' => $claim->business_listing_id,
                    'business_source' => $claim->business_source,
                ],
            );

            $claim->delete();
        });
    }

    /** Admin moderation: approve a pending claim. */
    public function approve(MedicineClaim $claim, AdminUser $admin): MedicineClaim
    {
        $fresh = DB::transaction(function () use ($claim, $admin): MedicineClaim {
            $claim->update([
                'status' => MedicineClaim::STATUS_APPROVED,
                'approved_at' => now(),
                'approved_by' => $admin->id,
                'rejected_at' => null,
                'rejected_by' => null,
                'reject_reason' => null,
                'revoked_at' => null,
                'revoked_by' => null,
                'revoke_reason' => null,
            ]);

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM,
                $claim->id,
                MedicineCatalogAuditLog::ACTION_APPROVED,
                MedicineCatalogAuditLog::ACTOR_ADMIN,
                $admin->id,
            );

            return $claim->fresh();
        });

        MedicineClaimApproved::dispatch($fresh);

        return $fresh;
    }

    /** Admin moderation: reject with a reason. */
    public function reject(MedicineClaim $claim, AdminUser $admin, string $reason): MedicineClaim
    {
        $fresh = DB::transaction(function () use ($claim, $admin, $reason): MedicineClaim {
            $claim->update([
                'status' => MedicineClaim::STATUS_REJECTED,
                'rejected_at' => now(),
                'rejected_by' => $admin->id,
                'reject_reason' => $reason,
                'approved_at' => null,
                'approved_by' => null,
            ]);

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM,
                $claim->id,
                MedicineCatalogAuditLog::ACTION_REJECTED,
                MedicineCatalogAuditLog::ACTOR_ADMIN,
                $admin->id,
                ['reason' => $reason],
            );

            return $claim->fresh();
        });

        MedicineClaimRejected::dispatch($fresh, $reason);

        return $fresh;
    }

    /**
     * Admin moderation: revoke an approved claim, pulling the business out of the
     * brand's supplier list. The row is kept (not deleted) so the revocation is
     * visible to both the admin and the owner.
     */
    public function revoke(MedicineClaim $claim, AdminUser $admin, ?string $reason = null): MedicineClaim
    {
        $fresh = DB::transaction(function () use ($claim, $admin, $reason): MedicineClaim {
            $claim->update([
                'status' => MedicineClaim::STATUS_REVOKED,
                'revoked_at' => now(),
                'revoked_by' => $admin->id,
                'revoke_reason' => $reason,
            ]);

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM,
                $claim->id,
                MedicineCatalogAuditLog::ACTION_REVOKED,
                MedicineCatalogAuditLog::ACTOR_ADMIN,
                $admin->id,
                ['reason' => $reason],
            );

            return $claim->fresh();
        });

        MedicineClaimRevoked::dispatch($fresh, $reason);

        return $fresh;
    }
}
