<?php

namespace App\Support\Medicines;

/**
 * One row of the supplier directory (§7.3) — a business that stocks a brand,
 * already redacted for the viewer who asked.
 *
 * ## `phone` is null-because-withheld OR null-because-absent, and that is FINE
 * The row deliberately does not say which. Distinguishing them per-row is exactly
 * the per-row redaction flag Appendix B decision #4 deleted from the contract:
 * the LIST carries the verdict (`contacts_redacted` / `contacts_require_login`)
 * and the client stamps it onto contactless rows. Re-adding a per-row flag here
 * would reopen the "No contact on file" vs "log in to view" mislabel that
 * decision closed.
 *
 * The point of dropping the value in SupplierDirectoryService rather than passing
 * it with a "hidden" flag: a DTO that never carries the number cannot leak it,
 * whatever a view or resource does next.
 */
final class SupplierEntry
{
    public function __construct(
        public readonly int $id,
        public readonly string $source,
        public readonly string $name,
        public readonly ?string $categorySlug,
        public readonly ?string $categoryLabel,
        public readonly ?string $location,
        public readonly ?string $phone,
        public readonly bool $isAvailable,
        /** Decimal-as-string: Laravel casts `decimal` to string, and the mobile
         *  client parses `own_price_npr` from string OR number (Appendix B). */
        public readonly ?string $ownPriceNpr,
        public readonly ?string $ownPriceTierLabel,
        /** §7.4 — may the VIEWER's business open a chat with this supplier? */
        public readonly bool $canMessage,
    ) {}

    /**
     * The wire shape. `phone` is OMITTED, not null-valued, when withheld — the
     * frozen contract says redacted rows "omit `phone` and `email` entirely".
     *
     * `email` is never emitted: neither directory table has an email column (see
     * SupplierController's docblock). Absent is honest; `'email' => null` would
     * imply a field that could one day be filled by the same gate.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'id' => $this->id,
            'source' => $this->source,
            'name' => $this->name,
            'category_slug' => $this->categorySlug,
            'category_label' => $this->categoryLabel,
            'location' => $this->location,
            'phone' => $this->phone,
            'is_available' => $this->isAvailable,
            'own_price_npr' => $this->ownPriceNpr,
            'own_price_tier_label' => $this->ownPriceTierLabel,
            'can_message' => $this->canMessage,
        ], static fn (mixed $value, string $key): bool => ! ($key === 'phone' && $value === null), ARRAY_FILTER_USE_BOTH);
    }
}
