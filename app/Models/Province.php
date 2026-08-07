<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Province extends Model
{
    use HasTranslatableJson;

    /**
     * Layer B/C (dynamic i18n): the translatable `name` is stored as a canonical
     * JSON column; `name_en`/`name_ne`/`name_ko` are STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name'];

    /** `name_en` is NOT NULL at the DB level (seeded/imported geo lookup). */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'name_en',
        'name_ne',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function districts(): HasMany
    {
        return $this->hasMany(District::class);
    }

    public function localLevels(): HasManyThrough
    {
        return $this->hasManyThrough(LocalLevel::class, District::class);
    }
}
