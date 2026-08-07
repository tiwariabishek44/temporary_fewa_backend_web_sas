<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class NewsCategory extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): `name` is stored as a canonical JSON column with
     * `name_en`/`name_ne`/`name_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name'];

    /**
     * `news_categories.name_en` is NOT NULL (name is required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'name_en',
        'name_ne',
        'slug',
        'is_active',
        'order_index',
    ];

    protected $casts = [
        'is_active' => 'bool',
    ];

    public function news(): BelongsToMany
    {
        return $this->belongsToMany(News::class, 'news_category_news')->withTimestamps();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order_index')->orderBy('name_en');
    }

    public function localizedName(string $locale): string
    {
        return $this->localized('name', $locale) ?? '';
    }
}
