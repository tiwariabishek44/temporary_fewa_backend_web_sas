<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingCategory extends Model
{
    use HasFactory, HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name', 'description'];

    /**
     * `training_categories.name_en` is NOT NULL (name required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'name_en',
        'name_ne',
        'slug',
        'description_en',
        'description_ne',
        'order_index',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order_index' => 'integer',
    ];

    public function trainings(): HasMany
    {
        return $this->hasMany(Training::class);
    }

    public function localizedName(string $locale): string
    {
        return $this->localized('name', $locale) ?? '';
    }

    public function localizedDescription(string $locale): ?string
    {
        return $this->localized('description', $locale);
    }
}
