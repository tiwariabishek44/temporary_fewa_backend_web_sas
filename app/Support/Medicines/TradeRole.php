<?php

namespace App\Support\Medicines;

/**
 * Medicine Catalog v2 §6.1 — the trade roles.
 *
 * A trade role IS a business category. Roles ride on the EXISTING
 * `business_categories` / `ncda_business_categories` table and the EXISTING
 * single `business_listings.category_id` FK. There is deliberately NO role
 * pivot and NO role table: a business has exactly ONE category, therefore
 * exactly one trade role. (Decided 2026-07-14. An importer who also wholesales
 * must pick one; if that bites, the fix is a pivot — deferred, not forgotten.)
 *
 * The four FIXED roles are seeded `is_system = true` and are undeletable
 * (guarded in the model AND in TradeCategoryService). `OTHERS` is the permanent
 * fallback: deleting an admin-added optional category reassigns its listings to
 * Others rather than nulling them.
 *
 * These slugs are the ROW KEYS of every matrix in Settings (§7.1 capabilities,
 * §7.2 moderation, §7.4 communication).
 */
final class TradeRole
{
    public const MANUFACTURER = 'manufacturer';

    public const IMPORTER = 'importer';

    public const WHOLESALER = 'wholesaler-supplier';

    public const RETAILER = 'retailer';

    /** Permanent fallback for orphaned listings. Fixed, but carries no capability. */
    public const OTHERS = 'others';

    /**
     * The four fixed trade roles, in display order.
     *
     * @return array<int, string>
     */
    public static function fixed(): array
    {
        return [self::MANUFACTURER, self::IMPORTER, self::WHOLESALER, self::RETAILER];
    }

    /**
     * Every slug that is `is_system` — the four roles PLUS Others. All are
     * undeletable; Others additionally must always exist, because it is the
     * reassignment target when an optional category is deleted.
     *
     * @return array<int, string>
     */
    public static function system(): array
    {
        return [...self::fixed(), self::OTHERS];
    }

    public static function isSystem(?string $slug): bool
    {
        return $slug !== null && in_array($slug, self::system(), true);
    }

    /**
     * Whether this slug is one of the FOUR trade roles that may actually hold
     * capabilities and message routes.
     *
     * Deliberately EXCLUDES `others` (and every admin-added optional category).
     * Spec Appendix A.2: "`others` and any unknown slug are denied every capability
     * and every message route — deny by default", and that is enforced in the
     * READER, not in the UI: `others` is the reassignment target when an optional
     * category is deleted, so it accumulates REAL listings. A hostile or stale row
     * written straight into `app_settings` must not be able to hand those listings
     * the right to claim a company.
     */
    public static function isFixed(?string $slug): bool
    {
        return $slug !== null && in_array($slug, self::fixed(), true);
    }

    /**
     * Seed definitions for the system categories. `name_ne` is required by the
     * DB on both category tables (NOT NULL), so every row carries one.
     *
     * @return array<int, array{slug: string, name_en: string, name_ne: string}>
     */
    public static function definitions(): array
    {
        return [
            ['slug' => self::MANUFACTURER, 'name_en' => 'Manufacturer', 'name_ne' => 'उत्पादक'],
            ['slug' => self::IMPORTER, 'name_en' => 'Importer', 'name_ne' => 'आयातकर्ता'],
            ['slug' => self::WHOLESALER, 'name_en' => 'Wholesaler / Supplier', 'name_ne' => 'थोक विक्रेता / आपूर्तिकर्ता'],
            ['slug' => self::RETAILER, 'name_en' => 'Retailer', 'name_ne' => 'खुद्रा विक्रेता'],
            ['slug' => self::OTHERS, 'name_en' => 'Others', 'name_ne' => 'अन्य'],
        ];
    }

    /**
     * Legacy slug/name → fixed-role slug.
     *
     * Two prior sources planted overlapping, differently-named categories:
     *   - SeedDefaultCategories (both directories): `retail`, `suppliers`, `manufacturer`
     *   - ImportWholesalePharmaciesCommand: name_en `Wholesale`, `Retail`, `Importer`, `Manufacturer`
     *
     * Reconciliation RENAMES the existing row in place (same primary key, new
     * slug/name) rather than creating a new row and deleting the old one — so
     * every listing already pointing at it keeps its `category_id` and NOTHING
     * is orphaned. That is the whole reason this map exists.
     *
     * Keys are matched case-insensitively against BOTH the slug and name_en.
     *
     * @return array<string, string>
     */
    public static function legacyAliases(): array
    {
        return [
            // slug forms
            'retail' => self::RETAILER,
            'retailer' => self::RETAILER,
            'suppliers' => self::WHOLESALER,
            'supplier' => self::WHOLESALER,
            'wholesale' => self::WHOLESALER,
            'wholesaler' => self::WHOLESALER,
            'manufacturer' => self::MANUFACTURER,
            'importer' => self::IMPORTER,
            // name_en forms (the import command created these by name)
            'wholesale / retail' => self::WHOLESALER,
        ];
    }

    /**
     * §7.1 default capability matrix. NCDA edits it freely from Settings; this
     * is only what an unconfigured tenant starts with.
     *
     * @return array<string, array<string, bool>>
     */
    public static function defaultCapabilities(): array
    {
        return [
            self::MANUFACTURER => [
                MedicineCapability::SUBMIT_MEDICINES => true,
                MedicineCapability::CLAIM_MEDICINES => false,
                MedicineCapability::CLAIM_COMPANY => true,
            ],
            self::IMPORTER => [
                MedicineCapability::SUBMIT_MEDICINES => true,
                MedicineCapability::CLAIM_MEDICINES => true,
                MedicineCapability::CLAIM_COMPANY => true,
            ],
            self::WHOLESALER => [
                MedicineCapability::SUBMIT_MEDICINES => false,
                MedicineCapability::CLAIM_MEDICINES => true,
                MedicineCapability::CLAIM_COMPANY => false,
            ],
            self::RETAILER => [
                MedicineCapability::SUBMIT_MEDICINES => false,
                MedicineCapability::CLAIM_MEDICINES => true,
                MedicineCapability::CLAIM_COMPANY => false,
            ],
            self::OTHERS => [
                MedicineCapability::SUBMIT_MEDICINES => false,
                MedicineCapability::CLAIM_MEDICINES => false,
                MedicineCapability::CLAIM_COMPANY => false,
            ],
        ];
    }

    /**
     * §7.4 default communication matrix — who may MESSAGE whom.
     * Rows = sender category, columns = recipient category.
     *
     * Note it is NOT symmetric and is independently editable in both directions:
     * a Retailer may message a Manufacturer, but a Manufacturer may not message
     * a Retailer (the manufacturer sells through the chain, not to the shop).
     *
     * @return array<string, array<string, bool>>
     */
    public static function defaultCommunication(): array
    {
        return [
            self::MANUFACTURER => [
                self::MANUFACTURER => false,
                self::IMPORTER => true,
                self::WHOLESALER => true,
                self::RETAILER => false,
            ],
            self::IMPORTER => [
                self::MANUFACTURER => true,
                self::IMPORTER => false,
                self::WHOLESALER => true,
                self::RETAILER => false,
            ],
            self::WHOLESALER => [
                self::MANUFACTURER => false,
                self::IMPORTER => true,
                self::WHOLESALER => false,
                self::RETAILER => true,
            ],
            self::RETAILER => [
                self::MANUFACTURER => true,
                self::IMPORTER => true,
                self::WHOLESALER => true,
                self::RETAILER => false,
            ],
        ];
    }
}
