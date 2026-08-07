<?php

namespace App\Models;

use App\Casts\JsonArrayPreserveFloat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RemittanceEntry extends Model
{
    use HasFactory;

    protected $fillable = ['custom_fields', 'is_example', 'is_active', 'sort_order'];

    protected $casts = [
        'custom_fields' => JsonArrayPreserveFloat::class,
        'is_example' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** Best-effort display label even if the tenant deleted the name field. */
    public function displayTitle(): string
    {
        $cf = $this->custom_fields ?? [];

        return $cf['name_en'] ?? $cf['name_ne'] ?? ('Provider #'.$this->id);
    }
}
