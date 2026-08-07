<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single price band (tier) for a {@see PriceItem}, optionally effective-dated.
 *
 * Ported from the fewatech monolith — the real prices for imported tenants
 * (e.g. lak) live here, not in the flat price_* columns on price_items.
 */
class PriceItemTier extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /** @var list<string> */
    public const TIERS = ['stockist', 'distributor', 'wholesale', 'retail', 'mrp'];

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, exposed as `_en`/`_ne`/`_ko` STORED generated columns.
     * `notes_en`/`notes_ne` were both nullable — no required-locale guard.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['notes'];

    /** @var list<string> */
    protected $fillable = [
        'price_item_id',
        'tier',
        'amount_npr',
        'effective_from',
        'effective_to',
        'is_active',
        'notes_en',
        'notes_ne',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_npr' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PriceItem::class, 'price_item_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Whether this tier's effective window contains the given date. Open-ended
     * bounds (null from/to) are treated as unbounded.
     */
    public function isEffectiveOn(CarbonImmutable $date): bool
    {
        $from = $this->effective_from ? CarbonImmutable::parse($this->effective_from) : null;
        $to = $this->effective_to ? CarbonImmutable::parse($this->effective_to) : null;

        if ($from && $date->lt($from)) {
            return false;
        }

        if ($to && $date->gt($to)) {
            return false;
        }

        return true;
    }
}
