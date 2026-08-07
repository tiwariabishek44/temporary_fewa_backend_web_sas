<?php

namespace App\Services\Medicines\Exceptions;

use RuntimeException;

/**
 * Thrown when something tries to delete one of the FIXED business categories —
 * the four trade roles (Manufacturer, Importer, Wholesaler/Supplier, Retailer)
 * or the permanent `others` fallback (§6.1).
 *
 * Guarded in the MODEL (a `deleting` hook, so no code path can slip past it —
 * not an admin panel, not a console command, not a future service) as well as in
 * TradeCategoryService, which is the UI-facing entry point and produces the
 * friendly message. Deleting a trade role would strand every listing that holds
 * it and blank a whole row of the capability matrix.
 */
class SystemCategoryException extends RuntimeException
{
    public static function cannotDelete(string $slug): self
    {
        return new self("business category '{$slug}' is a fixed trade role and cannot be deleted");
    }
}
