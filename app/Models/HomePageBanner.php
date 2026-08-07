<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomePageBanner extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`title`, `image_alt`), with `_en`/`_ne`/`_ko` exposed as STORED
     * generated columns derived from the JSON. See HasTranslatableJson. Neither
     * base is NOT NULL.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'image_alt'];

    protected $fillable = [
        'home_page_id',
        'title_en',
        'title_ne',
        'image_path',
        'image_alt_en',
        'image_alt_ne',
        'click_url',
        'weight',
        'order_index',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'weight' => 'integer',
        'order_index' => 'integer',
    ];

    public function homePage(): BelongsTo
    {
        return $this->belongsTo(HomePage::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
