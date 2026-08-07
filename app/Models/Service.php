<?php

namespace App\Models;

use App\Casts\JsonArrayPreserveFloat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    use HasFactory;

    protected $fillable = ['service_category_id', 'custom_fields', 'is_example', 'is_active', 'sort_order'];

    protected $casts = [
        'custom_fields' => JsonArrayPreserveFloat::class,
        'is_example' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /** Best-effort display label even if the tenant deleted the Title field. */
    public function displayTitle(): string
    {
        $cf = $this->custom_fields ?? [];

        return $cf['title_en'] ?? $cf['title_ne'] ?? ('Service #'.$this->id);
    }
}
