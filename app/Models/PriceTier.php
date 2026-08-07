<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * A trade price tier. FIXED list of five, seeded by PriceTierSeeder, undeletable.
 *
 * The five keys deliberately match the existing `price_item_tiers` enum so the
 * vocabulary stays consistent across the codebase.
 *
 * "Undeletable" is enforced here, at the model layer, because a DB constraint
 * cannot express it: `medicine_prices.tier_id` / `medicine_claims.own_price_tier_id`
 * only block deletion of a tier that is CURRENTLY referenced. An unreferenced
 * tier would otherwise be deletable, and deleting e.g. `mrp` would silently break
 * the compulsory-MRP rule in MedicineSubmissionService. The `key` is likewise
 * frozen: renaming `mrp` would break every lookup by key.
 */
class PriceTier extends Model
{
    public const KEY_STOCKIST = 'stockist';

    public const KEY_DISTRIBUTOR = 'distributor';

    public const KEY_WHOLESALE = 'wholesale';

    public const KEY_RETAIL = 'retail';

    public const KEY_MRP = 'mrp';

    /** The fixed five, in trade order (cheapest tier first). */
    public const FIXED_KEYS = [
        self::KEY_STOCKIST,
        self::KEY_DISTRIBUTOR,
        self::KEY_WHOLESALE,
        self::KEY_RETAIL,
        self::KEY_MRP,
    ];

    protected $fillable = ['key', 'label', 'sort_order'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $tier): void {
            if (in_array($tier->key, self::FIXED_KEYS, true)) {
                throw new RuntimeException(
                    "Price tier '{$tier->key}' is a fixed tier and cannot be deleted."
                );
            }
        });

        static::updating(function (self $tier): void {
            if (! $tier->isDirty('key')) {
                return;
            }

            $original = $tier->getOriginal('key');

            if (in_array($original, self::FIXED_KEYS, true)) {
                throw new RuntimeException(
                    "Price tier key '{$original}' is fixed and cannot be changed."
                );
            }
        });
    }

    /** @return HasMany<MedicinePrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(MedicinePrice::class, 'tier_id');
    }

    public function isMrp(): bool
    {
        return $this->key === self::KEY_MRP;
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public static function mrpId(): ?int
    {
        $id = static::query()->where('key', self::KEY_MRP)->value('id');

        return $id !== null ? (int) $id : null;
    }
}
