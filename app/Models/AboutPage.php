<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AboutPage extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns derived
     * from the JSON. See HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = [
        'banner_title',
        'banner_subtitle',
        'story_title',
        'story_body',
        'story_image_alt',
    ];

    /**
     * Bases whose `en` value must be non-empty at save time (a clear PHP guard
     * over the DB NOT NULL). `banner_title`/`story_title` are `required` in the
     * editor and always carry content, so guarding them is safe.
     *
     * `story_body` is DELIBERATELY EXCLUDED even though its generated `story_body_en`
     * column stays DB NOT NULL: the editor treats the story body as optional and
     * self-bootstraps the singleton row with `story_body_en = ''` (an empty
     * string, which satisfies the DB NOT NULL constraint). The trait's guard
     * rejects '', so listing `story_body` here would break that bootstrap. The DB
     * still rejects a genuine SQL NULL — identical to the pre-hybrid behaviour.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = [
        'banner_title',
        'story_title',
    ];

    protected $fillable = [
        'banner_title_en',
        'banner_title_ne',
        'banner_subtitle_en',
        'banner_subtitle_ne',
        'banner_image_path',
        'story_title_en',
        'story_title_ne',
        'story_body_en',
        'story_body_ne',
        'story_image_path',
        'story_image_alt_en',
        'story_image_alt_ne',
        'is_published',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_published' => 'boolean',
    ];

    public function mottos(): HasMany
    {
        return $this->hasMany(AboutPageMotto::class)->orderBy('order_index');
    }

    public function values(): HasMany
    {
        return $this->hasMany(AboutPageValue::class)->orderBy('order_index');
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(AboutPageFaq::class)->orderBy('order_index');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }
}
