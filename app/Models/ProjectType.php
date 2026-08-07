<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectType extends Model
{
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-base stored as a canonical JSON
     * column, exposed as `_en`/`_ne`/`_ko` STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['label'];

    /** `label` (label_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['label'];

    protected $fillable = [
        'label_en',
        'label_ne',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'bool',
    ];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function localizedLabel(string $locale): string
    {
        return $this->localized('label', $locale) ?? '';
    }
}
