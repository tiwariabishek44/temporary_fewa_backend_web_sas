<?php

namespace App\Services\Medicines\Exceptions;

use RuntimeException;

/**
 * Thrown when a business attempts an act its trade role does not permit under
 * the Settings capability matrix (§7.1) — e.g. a Retailer submitting a brand
 * when the matrix says only Manufacturers and Importers may.
 *
 * Also thrown when the caller has no business listing at all, or when the
 * listing is not yet approved: both are "no capability", not a special case.
 */
class CapabilityDeniedException extends RuntimeException
{
    public static function for(string $capability): self
    {
        return new self("business is not permitted to: {$capability}");
    }

    public static function noBusiness(): self
    {
        return new self('caller has no approved business listing');
    }

    /**
     * The caller's business is not the one that contributed this record.
     *
     * Deliberately the SAME EXCEPTION TYPE as a capability denial, not a sibling
     * class and not a 404: a caller must not be able to tell "this brand is not
     * mine" apart from "my role may not do this" apart from "no such brand", or the
     * refusal itself becomes an oracle for enumerating other businesses'
     * unpublished submissions. The message differs for the log; the TYPE — and so
     * the HTTP status a caller maps it to — must not.
     */
    public static function notTheOwner(): self
    {
        return new self('caller\'s business did not contribute this record');
    }
}
