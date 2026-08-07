<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SeoMeta extends Model
{
    use HasTranslatableJson;

    protected $table = 'seo_meta';

    /**
     * Layer B (dynamic i18n): translatable PROSE field-bases stored as canonical
     * JSON columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     * Structural fields (`og_locale_en`/`og_locale_ne` — constants like `en_US`,
     * `og_type`, `og_image`, `twitter_*`, `canonical_url`, `no_index`, …) stay
     * plain columns and are intentionally excluded. See HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = [
        'meta_title',
        'meta_description',
        'meta_keywords',
        'og_title',
        'og_description',
        'twitter_title',
        'twitter_description',
    ];

    /**
     * No prose `_en` column was NOT NULL in the original schema.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = [];

    protected $fillable = [
        'metable_type',
        'metable_id',
        'route_name',
        'meta_title_en',
        'meta_title_ne',
        'meta_description_en',
        'meta_description_ne',
        'meta_keywords_en',
        'meta_keywords_ne',
        'og_title_en',
        'og_title_ne',
        'og_description_en',
        'og_description_ne',
        'og_image',
        'og_type',
        'og_locale_en',
        'og_locale_ne',
        'twitter_card',
        'twitter_site',
        'twitter_creator',
        'twitter_title_en',
        'twitter_title_ne',
        'twitter_description_en',
        'twitter_description_ne',
        'twitter_image',
        'canonical_url',
        'no_index',
        'no_follow',
    ];

    protected $casts = [
        'no_index' => 'boolean',
        'no_follow' => 'boolean',
    ];

    public function metable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get meta data for a specific locale
     */
    public function forLocale(string $locale): array
    {
        $suffix = $locale === 'ne' ? '_ne' : '_en';

        return [
            'meta_title' => $this->localized('meta_title', $locale),
            'meta_description' => $this->localized('meta_description', $locale),
            'meta_keywords' => $this->localized('meta_keywords', $locale),
            'og_title' => $this->localized('og_title', $locale),
            'og_description' => $this->localized('og_description', $locale),
            'og_image' => $this->og_image,
            'og_type' => $this->og_type,
            'og_locale' => $this->{"og_locale{$suffix}"} ?? $this->og_locale_en,
            'twitter_title' => $this->localized('twitter_title', $locale),
            'twitter_description' => $this->localized('twitter_description', $locale),
            'twitter_image' => $this->twitter_image,
            'twitter_card' => $this->twitter_card,
            'twitter_site' => $this->twitter_site,
            'twitter_creator' => $this->twitter_creator,
            'canonical_url' => $this->canonical_url,
            'no_index' => $this->no_index,
            'no_follow' => $this->no_follow,
        ];
    }
}
