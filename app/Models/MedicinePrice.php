<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One (brand, tier) price. The unit↔tier linkage is made PER MEDICINE at
 * add-time — a box of one brand is 100 tablets, of another 60.
 *
 * `qty` is the pack-to-base-unit number, and it is the whole point of the table:
 * without it, "Rs 650 / Box" and "Rs 7 / Tablet" are not comparable. With it,
 * the UI can render "Rs 6.50/tablet" for the box. See pricePerBaseUnit().
 */
class MedicinePrice extends Model
{
    /** @use HasFactory<\Database\Factories\MedicinePriceFactory> */
    use HasFactory;

    protected $fillable = ['medicine_id', 'tier_id', 'unit_id', 'qty', 'price_npr'];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'price_npr' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Medicine, $this> */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /** @return BelongsTo<PriceTier, $this> */
    public function tier(): BelongsTo
    {
        return $this->belongsTo(PriceTier::class, 'tier_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Price of ONE base unit at this tier — what makes tiers comparable.
     *
     *   Box, qty 100, Rs 650.00  ->  6.50
     *   Tablet, qty 1, Rs 7.00   ->  7.00
     *
     * NULL when the price is unknown (legacy rows migrated off `pack_sizes`
     * carry a unit and a qty but no price) or when qty is unknown/zero — we
     * return null rather than dividing by zero or pretending the pack price is
     * the unit price.
     */
    public function pricePerBaseUnit(): ?float
    {
        if ($this->price_npr === null) {
            return null;
        }

        $qty = $this->qty;

        if ($qty === null || $qty < 1) {
            return null;
        }

        return round(((float) $this->price_npr) / $qty, 2);
    }

    /**
     * Accessor form of {@see pricePerBaseUnit()} so views/resources can use
     * `$price->price_per_base_unit`.
     */
    public function getPricePerBaseUnitAttribute(): ?float
    {
        return $this->pricePerBaseUnit();
    }

    public function scopeForTierKey(Builder $query, string $key): Builder
    {
        return $query->whereHas('tier', fn (Builder $t) => $t->where('key', $key));
    }
}
