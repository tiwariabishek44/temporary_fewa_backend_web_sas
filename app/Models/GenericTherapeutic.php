<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The generic <-> therapeutic pivot, as a first-class model.
 *
 * It exists so `Generic::primaryTherapeutic()` can be a real HasOneThrough
 * relation. That matters: every read site in the codebase does
 * `$generic->therapeutic?->name`, and only a single-model relation (not a
 * BelongsToMany, which yields a Collection) can keep that shape working and
 * stay eager-loadable.
 */
class GenericTherapeutic extends Model
{
    protected $table = 'generic_therapeutic';

    protected $fillable = ['generic_id', 'therapeutic_id', 'is_primary'];

    protected $casts = [
        'is_primary' => 'boolean',
    ];
}
