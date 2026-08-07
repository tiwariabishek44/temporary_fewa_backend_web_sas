<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use App\Support\Prices\CurrentPriceResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceItem extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, exposed as `_en`/`_ne`/`_ko` STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name'];

    /** `name` (name_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'price_category_id',
        'name_en',
        'name_ne',
        'brand',
        'pack_size',
        'image_file_id',
        'price_stockist',
        'price_distributor',
        'price_wholesale',
        'price_retail',
        'price_mrp',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price_stockist' => 'decimal:2',
        'price_distributor' => 'decimal:2',
        'price_wholesale' => 'decimal:2',
        'price_retail' => 'decimal:2',
        'price_mrp' => 'decimal:2',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(PriceCategory::class, 'price_category_id');
    }

    /**
     * @return HasMany<PriceItemTier, $this>
     */
    public function tiers(): HasMany
    {
        return $this->hasMany(PriceItemTier::class, 'price_item_id');
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }

    /**
     * Public URL of the product image, or null when none is attached.
     */
    public function imageUrl(): ?string
    {
        return $this->image?->url();
    }

    /**
     * Current price per tier, resolved from `price_item_tiers` (active +
     * effective), with the flat `price_*` columns as a per-tier fallback.
     *
     * @return array<string, float|null>
     */
    public function getCurrentPricesAttribute(): array
    {
        return app(CurrentPriceResolver::class)->forItem($this);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort_order')->orderBy('id');
    }

    public function localizedName(string $locale): string
    {
        return $this->localized('name', $locale) ?? '';
    }
}
