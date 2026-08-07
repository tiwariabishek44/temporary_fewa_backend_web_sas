<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrivacyPolicyPage extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`banner_title`, `banner_subtitle`), with `_en`/`_ne`/`_ko`
     * exposed as STORED generated columns derived from the JSON. See
     * HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['banner_title', 'banner_subtitle'];

    /**
     * Only `banner_title_en` was originally NOT NULL (`banner_subtitle_en` is
     * nullable), so only `banner_title`'s `en` generated column stays NOT NULL.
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
        'is_published',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_published' => 'boolean',
    ];

    public function sections(): HasMany
    {
        return $this->hasMany(PrivacyPolicySection::class)->orderBy('order_index');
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
