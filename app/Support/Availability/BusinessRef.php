<?php

namespace App\Support\Availability;

/**
 * A business listing resolved through a BusinessSource adapter, independent of
 * WHICH directory table it actually lives in (`business_listings`, or the NCDA
 * fork `ncda_business_listings`).
 *
 * `source` + `id` TOGETHER are the only safe way to reference a business
 * anywhere in the schema — see `availability_submissions`, `medicine_claims`,
 * `company_claims`, `companies.business_listing_*`. An id on its own is
 * ambiguous across the fork: id 7 is a different business in each table.
 *
 * `categoryId` / `categorySlug` (Medicine Catalog v2 §6.5) expose the business's
 * category so trade-role gates can be evaluated without the caller reaching into
 * a hardcoded categories table. In the medicine catalog the business category IS
 * the trade role — see App\Support\Medicines\TradeRole.
 *
 * `phone` / `categoryLabel` / `locationLabel` (Medicine Catalog v2 §7.3) are the
 * supplier-directory display fields. They live HERE, resolved by the adapter, for
 * the same reason `categorySlug` does: the supplier list must render identically
 * whichever directory a business lives in, and no caller may hardcode a table to
 * fetch a phone number.
 *
 * > **`phone` being present on the ref is NOT permission to render it.** §7.3
 * > makes the phone a SEPARATELY gated field — see
 * > App\Support\Medicines\CatalogVisibility::supplierPhoneVisible(). Resolving it
 * > and being allowed to show it are different questions, and only the resource
 * > layer answers the second.
 *
 * Every property after `status` is APPENDED with a default, so all existing
 * construction sites keep working unchanged.
 */
final class BusinessRef
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?int $userId,
        public readonly ?int $provinceId,
        public readonly ?int $districtId,
        public readonly ?int $localLevelId,
        public readonly ?float $gpsLat,
        public readonly ?float $gpsLng,
        public readonly string $status,
        public readonly string $source = 'business_listings',
        public readonly ?int $categoryId = null,
        public readonly ?string $categorySlug = null,
        public readonly ?string $phone = null,
        public readonly ?string $categoryLabel = null,
        public readonly ?string $locationLabel = null,
    ) {}

    public function isApproved(): bool
    {
        return $this->status === 'active';
    }
}
