<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomePageStat extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    protected $fillable = [
        'home_page_id',
        'stat_value',
        'description_en',
        'description_ne',
        'order_index',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * Layer B (dynamic i18n): `description` is stored as a canonical JSON column
     * and exposed as `description_en`/`description_ne`/`description_ko` STORED
     * generated columns. `stat_value` is a numeric figure — not translatable.
     */
    protected array $translatable = ['description'];

    protected $casts = [
        'is_active' => 'boolean',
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
