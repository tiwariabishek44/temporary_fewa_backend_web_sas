<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FrCampaignTier extends Model
{
    use HasTranslatableJson;

    protected $table = 'fr_campaign_tiers';

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     * Mirrors the already-converted parent `fr_campaigns`.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['label', 'description'];

    /**
     * `fr_campaign_tiers.label_en` is NOT NULL (tier label required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['label'];

    protected $fillable = [
        'fr_campaign_id',
        'label_en',
        'label_ne',
        'description_en',
        'description_ne',
        'amount_npr',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'amount_npr' => 'decimal:2',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(FrCampaign::class, 'fr_campaign_id');
    }

    public function donations(): HasMany
    {
        return $this->hasMany(FrDonation::class, 'fr_campaign_tier_id');
    }

    public function localizedLabel(string $locale): string
    {
        return $this->localized('label', $locale) ?? '';
    }

    public function localizedDescription(string $locale): ?string
    {
        return $this->localized('description', $locale);
    }
}
