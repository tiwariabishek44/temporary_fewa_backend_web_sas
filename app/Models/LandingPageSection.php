<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LandingPageSection extends Model
{
    public const TYPE_HERO = 'hero';

    public const TYPE_FEATURES = 'features';

    public const TYPE_TEXT = 'text';

    public const TYPE_CTA = 'cta';

    public const TYPE_FAQ = 'faq';

    public const TYPE_TESTIMONIALS = 'testimonials';

    public const TYPES = [
        self::TYPE_HERO => 'Hero',
        self::TYPE_FEATURES => 'Features grid',
        self::TYPE_TEXT => 'Text block',
        self::TYPE_CTA => 'Call to action',
        self::TYPE_FAQ => 'FAQ',
        self::TYPE_TESTIMONIALS => 'Testimonials',
    ];

    protected $connection = 'central';

    protected $table = 'landing_page_sections';

    protected $fillable = [
        'page_id',
        'type',
        'title',
        'subtitle',
        'content',
        'settings',
        'sort_order',
        'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'settings' => 'array',
            'is_visible' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class, 'page_id');
    }

    /**
     * Resolve a localized scalar from the content JSON.
     * Convention: `{key: {en: "...", ne: "..."}}` for bilingual fields,
     * or `{key: "..."}` for non-translatable values.
     */
    public function localized(string $key, ?string $locale = null): mixed
    {
        $locale ??= app()->getLocale();
        $content = $this->content ?? [];
        $value = $content[$key] ?? null;

        if (is_array($value)) {
            return $value[$locale] ?? $value['en'] ?? $value['ne'] ?? null;
        }

        return $value;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function items(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $items = $this->content['items'] ?? [];

        if (! is_array($items)) {
            return [];
        }

        return array_map(function ($item) use ($locale) {
            if (! is_array($item)) {
                return [];
            }
            $resolved = [];
            foreach ($item as $key => $value) {
                if (is_array($value) && (isset($value['en']) || isset($value['ne']))) {
                    $resolved[$key] = $value[$locale] ?? $value['en'] ?? $value['ne'] ?? null;
                } else {
                    $resolved[$key] = $value;
                }
            }
            return $resolved;
        }, $items);
    }
}
