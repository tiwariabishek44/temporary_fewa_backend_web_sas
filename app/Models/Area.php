<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Area extends Model
{
    use HasTranslatableJson;

    /**
     * Layer B/C (dynamic i18n): the translatable `name` is stored as a canonical
     * JSON column; `name_en`/`name_ne`/`name_ko` are STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name'];

    /** `name_en` is NOT NULL at the DB level (admin-managed geo subdivision). */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'local_level_id',
        'name_en',
        'name_ne',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function localLevel(): BelongsTo
    {
        return $this->belongsTo(LocalLevel::class);
    }
}
