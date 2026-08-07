<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContactPage extends Model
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
        'intro_title',
        'intro_body',
        'form_heading',
        'form_description',
        'form_success_message',
    ];

    /**
     * Only `banner_title_en` was originally NOT NULL — its required-locale
     * (`en`) generated column must stay NOT NULL.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['banner_title'];

    protected $fillable = [
        'banner_title_en',
        'banner_title_ne',
        'banner_subtitle_en',
        'banner_subtitle_ne',
        'banner_image_path',
        'intro_title_en',
        'intro_title_ne',
        'intro_body_en',
        'intro_body_ne',
        'form_heading_en',
        'form_heading_ne',
        'form_description_en',
        'form_description_ne',
        'form_success_message_en',
        'form_success_message_ne',
        'map_latitude',
        'map_longitude',
        'map_zoom',
        'is_published',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'map_latitude' => 'float',
        'map_longitude' => 'float',
    ];

    public function details(): HasMany
    {
        return $this->hasMany(ContactPageDetail::class)->orderBy('order_index');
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
