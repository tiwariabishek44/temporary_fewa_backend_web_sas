<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LocalLevel extends Model
{
    use HasTranslatableJson;

    /**
     * Layer B/C (dynamic i18n): the translatable `name` is stored as a canonical
     * JSON column; `name_en`/`name_ne`/`name_ko` are STORED generated columns.
     * `type` is a structural enum (municipality, rural_municipality, ...), NOT
     * translatable prose.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name'];

    /** `name_en` is NOT NULL at the DB level (seeded/imported geo lookup). */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'district_id',
        'name_en',
        'name_ne',
        'type',
        'ward_count',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'ward_count' => 'integer',
    ];

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class);
    }
}
