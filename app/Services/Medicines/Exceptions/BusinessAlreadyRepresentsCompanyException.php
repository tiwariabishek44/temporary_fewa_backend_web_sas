<?php

namespace App\Services\Medicines\Exceptions;

use RuntimeException;

/**
 * Thrown when a business that is ALREADY the recognised identity of one company
 * tries to become the identity of a second one (§6.3: one business → at most one
 * company).
 *
 * The mirror of CompanyAlreadyClaimedException, which guards the COMPANY side
 * ("this company already has a business"). Both halves of the invariant are
 * enforced independently by `companies_business_listing_unique` — but without this
 * check the DB is the FIRST thing to notice: a manufacturer with pending claims on
 * two companies gets the first approved, and the moderating admin's second approval
 * raised a raw QueryException (1062) → HTTP 500. DB integrity held (the transaction
 * rolled back, nothing double-linked); the admin just had no idea why.
 *
 * Carries the company it is already bound to, because that is the ONLY thing that
 * lets the admin act: "reject this one" vs "revoke the other first".
 */
class BusinessAlreadyRepresentsCompanyException extends RuntimeException
{
    public static function make(int $companyId, ?string $companyName = null): self
    {
        $label = $companyName !== null && $companyName !== ''
            ? "{$companyName} (company {$companyId})"
            : "company {$companyId}";

        return new self("this business already represents {$label}");
    }
}
