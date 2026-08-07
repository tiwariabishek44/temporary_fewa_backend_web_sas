<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HomePage extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): the 22 translatable field-bases stored as canonical
     * JSON columns and exposed as `{base}_en`/`{base}_ne`/`{base}_ko` STORED
     * generated columns. Non-translatable columns (image paths, urls, flags,
     * counts) are untouched.
     *
     * @var array<int, string>
     */
    protected array $translatable = [
        'banner_image_alt',
        'who_title',
        'who_subtitle',
        'who_description',
        'who_image_alt',
        'vision',
        'mission',
        'objectives',
        'president_title',
        'president_subtitle',
        'president_body',
        'president_name',
        'president_position',
        'associates_title',
        'associates_subtitle',
        'latest_news_title',
        'latest_news_cta',
        'mobile_app_title',
        'mobile_app_body',
        'mobile_app_cta_label',
        'mobile_app_image_alt',
        'mobile_app_image_2_alt',
    ];

    /**
     * Only `who_title_en` is NOT NULL at the DB (matches the original schema);
     * every other suffix column is nullable.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['who_title'];

    protected $fillable = [
        'banner_image_path',
        'banner_image_alt_en',
        'banner_image_alt_ne',
        'banner_mobile_image_path',
        'who_title_en',
        'who_title_ne',
        'who_subtitle_en',
        'who_subtitle_ne',
        'who_description_en',
        'who_description_ne',
        'who_image_path',
        'who_image_alt_en',
        'who_image_alt_ne',
        'vision_en',
        'vision_ne',
        'mission_en',
        'mission_ne',
        'objectives_en',
        'objectives_ne',
        'president_title_en',
        'president_title_ne',
        'president_subtitle_en',
        'president_subtitle_ne',
        'president_body_en',
        'president_body_ne',
        'president_photo_path',
        'president_name_en',
        'president_name_ne',
        'president_position_en',
        'president_position_ne',
        'associates_title_en',
        'associates_title_ne',
        'associates_subtitle_en',
        'associates_subtitle_ne',
        'latest_news_title_en',
        'latest_news_title_ne',
        'latest_news_cta_en',
        'latest_news_cta_ne',
        'latest_news_limit',
        'mobile_app_is_active',
        'mobile_app_title_en',
        'mobile_app_title_ne',
        'mobile_app_body_en',
        'mobile_app_body_ne',
        'mobile_app_cta_label_en',
        'mobile_app_cta_label_ne',
        'mobile_app_cta_url',
        'mobile_app_ios_url',
        'mobile_app_android_url',
        'mobile_app_apk_url',
        'mobile_app_image_path',
        'mobile_app_image_alt_en',
        'mobile_app_image_alt_ne',
        'mobile_app_image_2_path',
        'mobile_app_image_2_alt_en',
        'mobile_app_image_2_alt_ne',
        'is_published',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'latest_news_limit' => 'integer',
        'mobile_app_is_active' => 'boolean',
    ];

    public function banners(): HasMany
    {
        return $this->hasMany(HomePageBanner::class)->orderBy('order_index')->orderBy('id');
    }

    public function stats(): HasMany
    {
        return $this->hasMany(HomePageStat::class)->orderBy('order_index')->orderBy('id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }
}
