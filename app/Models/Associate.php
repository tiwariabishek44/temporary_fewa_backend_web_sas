<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Associate extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /** field-bases stored as canonical JSON, exposed as _en/_ne/_ko generated cols */
    protected array $translatable = ['name', 'logo_alt'];

    protected $fillable = [
        'associate_type_id',
        'name_en',
        'name_ne',
        'logo_path',
        'logo_alt_en',
        'logo_alt_ne',
        'link_url',
        'is_active',
        'order_index',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order_index' => 'integer',
        'associate_type_id' => 'integer',
    ];

    public function associateType(): BelongsTo
    {
        return $this->belongsTo(AssociateType::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Default display ordering: order_index then id.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order_index')->orderBy('id');
    }
}
