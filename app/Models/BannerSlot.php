<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BannerSlot extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    protected $fillable = [
        'code',
        'name_en',
        'name_ne',
        'max_items',
        'is_active',
    ];

    /**
     * Layer B (dynamic i18n): `name` is stored as a canonical JSON column and
     * exposed as `name_en`/`name_ne`/`name_ko` STORED generated columns.
     */
    protected array $translatable = ['name'];

    /** `name_en` is NOT NULL at the DB level. */
    protected array $translatableNotNull = ['name'];

    protected $casts = [
        'is_active' => 'bool',
    ];

    public function assignments(): HasMany
    {
        return $this->hasMany(BannerSlotAssignment::class);
    }

    public function banners(): BelongsToMany
    {
        return $this->belongsToMany(Banner::class, 'banner_slot_assignments')
            ->withPivot(['weight', 'order_index', 'is_active'])
            ->withTimestamps();
    }
}
