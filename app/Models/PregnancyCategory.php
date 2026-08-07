<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PregnancyCategory extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'note', 'sort_order', 'is_active'];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function generics(): HasMany
    {
        return $this->hasMany(Generic::class);
    }
}
