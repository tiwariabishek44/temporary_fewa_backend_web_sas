<?php

namespace App\Services\Medicines\Exceptions;

use RuntimeException;

/**
 * Thrown when a company already has an approved business behind it and a second
 * business tries to claim it (§6.3: at most ONE approved business per company).
 *
 * The database enforces the same invariant independently, via a unique index over
 * a generated column — this exception is the readable half of that guard, not a
 * substitute for it. Two admins approving rival claims concurrently will hit the
 * DB constraint; a single caller hits this.
 */
class CompanyAlreadyClaimedException extends RuntimeException
{
    public static function make(int $companyId): self
    {
        return new self("company {$companyId} is already claimed by another business");
    }
}
