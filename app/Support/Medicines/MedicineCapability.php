<?php

namespace App\Support\Medicines;

/**
 * Medicine Catalog v2 §7.1 — the three capabilities a business may hold.
 *
 * Deliberately three verbs, not one "contribute" flag, because they are three
 * different acts with three different blast radii:
 *
 *  - SUBMIT_MEDICINES — create a BRAND in the catalog (Manufacturer, Importer).
 *  - CLAIM_MEDICINES  — declare "I SELL this" (supply; Wholesaler, Retailer,
 *                       Importer). Never creates catalog data.
 *  - CLAIM_COMPANY    — assert "this business IS Magnus Pharma" (identity).
 *                       Grants the right to add/edit brands under that company,
 *                       so it is always queued for approval (§7.2).
 *
 * These strings are the COLUMN KEYS of the Settings capability matrix.
 */
final class MedicineCapability
{
    public const SUBMIT_MEDICINES = 'submit_medicines';

    public const CLAIM_MEDICINES = 'claim_medicines';

    public const CLAIM_COMPANY = 'claim_company';

    /** @return array<int, string> */
    public static function all(): array
    {
        return [self::SUBMIT_MEDICINES, self::CLAIM_MEDICINES, self::CLAIM_COMPANY];
    }

    public static function isValid(string $capability): bool
    {
        return in_array($capability, self::all(), true);
    }

    /**
     * Moderation modes (§7.2). A capability whose moderation is `instant`
     * auto-approves on submit; `queue` parks the row as `pending`.
     */
    public const MODERATION_QUEUE = 'queue';

    public const MODERATION_INSTANT = 'instant';
}
