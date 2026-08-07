<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Therapeutic extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'systemic_id', 'is_active', 'sort_order'];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function systemic(): BelongsTo
    {
        return $this->belongsTo(Systemic::class);
    }

    /**
     * Was a HasMany on the now-dropped generics.therapeutic_id column. A generic
     * can carry several classes, so this is a BelongsToMany through the pivot.
     */
    public function generics(): BelongsToMany
    {
        return $this->belongsToMany(Generic::class, 'generic_therapeutic')
            ->withPivot('is_primary')
            ->withTimestamps();
    }
}
