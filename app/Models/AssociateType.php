<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssociateType extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /** field-bases stored as canonical JSON, exposed as _en/_ne/_ko generated cols */
    protected array $translatable = ['name', 'description'];

    /** bases whose required-locale (en) generated column is NOT NULL at the DB */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'name_en',
        'name_ne',
        'description_en',
        'description_ne',
        'placement',
        'is_active',
        'order_index',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order_index' => 'integer',
    ];

    /**
     * Associates belonging to this type, ordered for display.
     */
    public function associates(): HasMany
    {
        return $this->hasMany(Associate::class)->orderBy('order_index')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to a single placement key (see config/associates.php).
     */
    public function scopePlacement(Builder $query, string $placement): Builder
    {
        return $query->where('placement', $placement);
    }

    /**
     * Default display ordering: order_index then id.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order_index')->orderBy('id');
    }
}
