<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavingSchemeCategory extends Model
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
     * Both `name_en` and `name_ne` are NOT NULL at the DB level. The trait
     * guards the required (`en`) locale; the `ne` value is guaranteed present by
     * the admin-form validation (`name_ne` is `required`).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'name_en', 'name_ne', 'description_en', 'description_ne', 'position', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'position' => 'integer',
    ];

    public function schemes(): HasMany
    {
        return $this->hasMany(SavingScheme::class)->orderBy('sort_order');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('position');
    }
}
