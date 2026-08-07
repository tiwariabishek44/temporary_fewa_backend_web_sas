<?php

namespace App\Services\Medicines;

use App\Events\Medicines\CompanyClaimApproved;
use App\Events\Medicines\CompanyClaimRejected;
use App\Events\Medicines\CompanyClaimRevoked;
use App\Events\Medicines\CompanyClaimSubmitted;
use App\Models\AdminUser;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\MedicineCatalogAuditLog;
use App\Services\Medicines\Exceptions\BusinessAlreadyRepresentsCompanyException;
use App\Services\Medicines\Exceptions\CapabilityDeniedException;
use App\Services\Medicines\Exceptions\CompanyAlreadyClaimedException;
use App\Support\Availability\BusinessRef;
use App\Support\Medicines\MedicineCapability;
use Illuminate\Support\Facades\DB;

/**
 * Medicine Catalog v2 §6.3/§6.4 — the IDENTITY claim: "this business IS Magnus
 * Pharma".
 *
 * Reuses the codebase's existing, four-times-repeated moderation skeleton
 * (ListingService / ProductListingService / AvailabilitySubmissionService /
 * membership), rather than inventing a fifth:
 *
 *   owner submits → row starts `pending` → this service approves/rejects →
 *   an audit-log row on EVERY transition → a *Submitted/*Approved/*Rejected
 *   event → a listener notifies.
 *
 * Owner side is gated by CompanyClaimPolicy (ownership); admin side by
 * `admin.permission:medicines.moderate` middleware on the admin route. This
 * service does not re-check the admin permission — same split as every other
 * *Service in the repo.
 *
 * On approval it writes companies.business_listing_id + business_listing_source
 * (the unconstrained PAIR — a bare id cannot say which directory table it points
 * at, and NCDA runs the fork).
 */
final class CompanyClaimService
{
    public function __construct(private readonly CapabilityResolver $capabilities) {}

    /**
     * Owner-driven submission. Company claims are ALWAYS queued (§7.2) — the
     * identity claim grants brand-editing rights over the company, so there is
     * deliberately no auto-approve path here, whatever the settings say.
     *
     * Re-submitting after a rejection UPDATES the same row (the unique index is
     * on the (company, business) pair) rather than piling up dead rows.
     *
     * @throws CapabilityDeniedException the business's trade role may not claim companies
     * @throws CompanyAlreadyClaimedException another business already owns this company
     */
    public function submit(BusinessRef $business, Company $company): CompanyClaim
    {
        if (! $this->capabilities->allows($business, MedicineCapability::CLAIM_COMPANY)) {
            throw CapabilityDeniedException::for(MedicineCapability::CLAIM_COMPANY);
        }

        $this->assertClaimable($company, $business);

        $claim = DB::transaction(function () use ($business, $company): CompanyClaim {
            $claim = CompanyClaim::query()->updateOrCreate(
                [
                    'company_id' => $company->id,
                    'business_listing_id' => $business->id,
                    'business_source' => $business->source,
                ],
                [
                    'user_id' => $business->userId,
                    'business_name' => $business->name,
                    'status' => CompanyClaim::STATUS_PENDING,
                    'submitted_at' => now(),
                    'rejected_at' => null,
                    'rejected_by' => null,
                    'reject_reason' => null,
                    'revoked_at' => null,
                    'revoked_by' => null,
                    'revoke_reason' => null,
                ],
            );

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_COMPANY_CLAIM,
                $claim->id,
                $claim->wasRecentlyCreated
                    ? MedicineCatalogAuditLog::ACTION_SUBMITTED
                    : MedicineCatalogAuditLog::ACTION_EDITED,
                MedicineCatalogAuditLog::ACTOR_MEMBER,
                $business->userId,
                ['company_id' => $company->id, 'business_source' => $business->source],
            );

            return $claim;
        });

        CompanyClaimSubmitted::dispatch($claim);

        return $claim;
    }

    /**
     * Admin moderation: approve, and write the identity link onto the company.
     *
     * @throws CompanyAlreadyClaimedException a rival claim was approved first
     * @throws BusinessAlreadyRepresentsCompanyException this business is already the identity of
     *                                                   another company — approving would violate
     *                                                   companies_business_listing_unique (this used
     *                                                   to reach the admin as a raw 1062 → HTTP 500)
     */
    public function approve(CompanyClaim $claim, AdminUser $admin): CompanyClaim
    {
        $company = $claim->company()->firstOrFail();

        $this->assertClaimable($company, $claim->businessRef(), $claim);

        $fresh = DB::transaction(function () use ($claim, $company, $admin): CompanyClaim {
            $claim->update([
                'status' => CompanyClaim::STATUS_APPROVED,
                'approved_at' => now(),
                'approved_by' => $admin->id,
                'rejected_at' => null,
                'rejected_by' => null,
                'reject_reason' => null,
                'revoked_at' => null,
                'revoked_by' => null,
                'revoke_reason' => null,
            ]);

            // The identity link. BOTH halves — an id without a source resolves
            // against the wrong directory table.
            $company->update([
                'business_listing_id' => $claim->business_listing_id,
                'business_listing_source' => $claim->business_source,
            ]);

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_COMPANY_CLAIM,
                $claim->id,
                MedicineCatalogAuditLog::ACTION_APPROVED,
                MedicineCatalogAuditLog::ACTOR_ADMIN,
                $admin->id,
                ['company_id' => $company->id],
            );

            return $claim->fresh();
        });

        CompanyClaimApproved::dispatch($fresh);

        return $fresh;
    }

    /**
     * Admin moderation: reject with a reason. The company stays unlinked.
     */
    public function reject(CompanyClaim $claim, AdminUser $admin, string $reason): CompanyClaim
    {
        $fresh = DB::transaction(function () use ($claim, $admin, $reason): CompanyClaim {
            $claim->update([
                'status' => CompanyClaim::STATUS_REJECTED,
                'rejected_at' => now(),
                'rejected_by' => $admin->id,
                'reject_reason' => $reason,
                'approved_at' => null,
                'approved_by' => null,
            ]);

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_COMPANY_CLAIM,
                $claim->id,
                MedicineCatalogAuditLog::ACTION_REJECTED,
                MedicineCatalogAuditLog::ACTOR_ADMIN,
                $admin->id,
                ['reason' => $reason],
            );

            return $claim->fresh();
        });

        CompanyClaimRejected::dispatch($fresh, $reason);

        return $fresh;
    }

    /**
     * Admin moderation: revoke a previously approved claim.
     *
     * Clears the identity link on the company — but ONLY if the company still
     * points at THIS business. If an admin has since re-linked the company
     * elsewhere, revoking the old claim must not blank the new link.
     */
    public function revoke(CompanyClaim $claim, AdminUser $admin, ?string $reason = null): CompanyClaim
    {
        $fresh = DB::transaction(function () use ($claim, $admin, $reason): CompanyClaim {
            $company = $claim->company()->first();

            if ($company !== null
                && $company->business_listing_id === $claim->business_listing_id
                && $company->business_listing_source === $claim->business_source) {
                $company->update([
                    'business_listing_id' => null,
                    'business_listing_source' => null,
                ]);
            }

            $claim->update([
                'status' => CompanyClaim::STATUS_REVOKED,
                'revoked_at' => now(),
                'revoked_by' => $admin->id,
                'revoke_reason' => $reason,
            ]);

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_COMPANY_CLAIM,
                $claim->id,
                MedicineCatalogAuditLog::ACTION_REVOKED,
                MedicineCatalogAuditLog::ACTOR_ADMIN,
                $admin->id,
                ['reason' => $reason],
            );

            return $claim->fresh();
        });

        CompanyClaimRevoked::dispatch($fresh, $reason);

        return $fresh;
    }

    /**
     * Admin direct link — bypasses the queue entirely (§6.3: "Admin may ALSO link
     * directly").
     *
     * Writes an APPROVED claim row as well as the link, so the company's history
     * is complete: a company that is linked but has no claim row would look
     * unclaimed to the moderation queue and to any audit.
     *
     * @throws CompanyAlreadyClaimedException
     */
    public function linkDirectly(Company $company, BusinessRef $business, AdminUser $admin): CompanyClaim
    {
        $this->assertClaimable($company, $business);

        $fresh = DB::transaction(function () use ($company, $business, $admin): CompanyClaim {
            $claim = CompanyClaim::query()->updateOrCreate(
                [
                    'company_id' => $company->id,
                    'business_listing_id' => $business->id,
                    'business_source' => $business->source,
                ],
                [
                    'user_id' => $business->userId,
                    'business_name' => $business->name,
                    'status' => CompanyClaim::STATUS_APPROVED,
                    'submitted_at' => now(),
                    'approved_at' => now(),
                    'approved_by' => $admin->id,
                    'rejected_at' => null,
                    'rejected_by' => null,
                    'reject_reason' => null,
                    'revoked_at' => null,
                    'revoked_by' => null,
                    'revoke_reason' => null,
                ],
            );

            $company->update([
                'business_listing_id' => $business->id,
                'business_listing_source' => $business->source,
            ]);

            MedicineCatalogAuditLog::record(
                MedicineCatalogAuditLog::SUBJECT_COMPANY_CLAIM,
                $claim->id,
                MedicineCatalogAuditLog::ACTION_LINKED,
                MedicineCatalogAuditLog::ACTOR_ADMIN,
                $admin->id,
                ['company_id' => $company->id, 'bypassed_queue' => true],
            );

            return $claim->fresh();
        });

        CompanyClaimApproved::dispatch($fresh);

        return $fresh;
    }

    /**
     * The identity link is one-to-one, and BOTH sides have to be checked.
     *
     * `companies_business_listing_unique` is a unique index on the
     * (business_listing_id, business_listing_source) PAIR, so it enforces the
     * invariant in BOTH directions at once:
     *
     *   COMPANY side   — at most one approved business per company (§6.3).
     *   BUSINESS side  — at most one company per business.
     *
     * The service used to check only the company side, so the business side was
     * discovered by the DATABASE: a manufacturer with pending claims on Alpha and
     * Beta got Alpha approved, and the admin's second approval blew up with a raw
     * QueryException (1062) → HTTP 500. Integrity held — the transaction rolled
     * back and nothing double-linked — but a moderator cannot act on a 500.
     *
     * Both checks stay belt-and-braces with the index (two admins approving rival
     * claims concurrently still race, and the index still wins), but the ordinary
     * single-caller path now gets a domain exception it can render.
     *
     * A claim is allowed when the company is unclaimed, or already claimed by the
     * SAME business (re-submit / re-approve is idempotent, not a conflict).
     *
     * @throws CapabilityDeniedException
     * @throws CompanyAlreadyClaimedException the company already has a business
     * @throws BusinessAlreadyRepresentsCompanyException the business already has a company
     */
    private function assertClaimable(
        Company $company,
        ?BusinessRef $business,
        ?CompanyClaim $ignoreClaim = null,
    ): void {
        if ($business === null) {
            throw CapabilityDeniedException::noBusiness();
        }

        // ---- COMPANY side -------------------------------------------------
        if ($company->isClaimed()
            && ! ($company->business_listing_id === $business->id
                && $company->business_listing_source === $business->source)) {
            throw CompanyAlreadyClaimedException::make($company->id);
        }

        $rival = CompanyClaim::query()
            ->where('company_id', $company->id)
            ->where('status', CompanyClaim::STATUS_APPROVED)
            ->when(
                $ignoreClaim !== null,
                fn ($q) => $q->whereKeyNot($ignoreClaim->getKey())
            )
            ->where(fn ($q) => $q
                ->where('business_listing_id', '!=', $business->id)
                ->orWhere('business_source', '!=', $business->source))
            ->exists();

        if ($rival) {
            throw CompanyAlreadyClaimedException::make($company->id);
        }

        // ---- BUSINESS side ------------------------------------------------
        // withTrashed: `companies` soft-deletes, and a soft-deleted row STILL
        // occupies the unique index. Querying the default scope would miss it and
        // hand the 1062 straight back to the admin — the exact bug being closed.
        $boundElsewhere = Company::withTrashed()
            ->where('business_listing_id', $business->id)
            ->where('business_listing_source', $business->source)
            ->whereKeyNot($company->getKey())
            ->first(['id', 'name']);

        if ($boundElsewhere !== null) {
            throw BusinessAlreadyRepresentsCompanyException::make(
                (int) $boundElsewhere->id,
                $boundElsewhere->name,
            );
        }
    }
}
