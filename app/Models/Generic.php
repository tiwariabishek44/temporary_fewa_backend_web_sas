<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class Generic extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const TYPE_INDICATION = 'indication';

    public const TYPE_CONTRA_INDICATION = 'contra_indication';

    protected $fillable = [
        'name', 'slug',
        'description', 'adult_dose', 'child_dose', 'renal_dose', 'general_dose',
        'side_effects', 'precautions', 'administration', 'mode_of_action',
        'interactions', 'indication_text', 'contra_indication_text',
        'pregnancy_category_id',
        'is_active',
    ];

    protected $casts = [
        'is_active'             => 'boolean',
        'pregnancy_category_id' => 'integer',
    ];

    /**
     * Every therapeutic class this generic belongs to.
     *
     * DIMS gives 291 of its 1,853 generics more than one class (up to 5), and
     * 212 none at all — so the pivot, not a scalar FK, is the real shape.
     */
    public function therapeutics(): BelongsToMany
    {
        return $this->belongsToMany(Therapeutic::class, 'generic_therapeutic')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    /**
     * The one class shown wherever the UI has room for exactly one.
     *
     * Deliberately a HasOneThrough and not a filtered BelongsToMany: it must
     * resolve to a Model, not a Collection, so that the read sites inherited
     * from the scalar-FK era (`?->name`, `whenLoaded(...)`, `with(...)`) keep
     * working unchanged.
     */
    public function primaryTherapeutic(): HasOneThrough
    {
        return $this->hasOneThrough(
            Therapeutic::class,
            GenericTherapeutic::class,
            'generic_id',      // FK on generic_therapeutic -> generics
            'id',              // PK on therapeutics
            'id',              // local key on generics
            'therapeutic_id',  // local key on generic_therapeutic -> therapeutics
        )->where('generic_therapeutic.is_primary', true);
    }

    public function pregnancyCategory(): BelongsTo
    {
        return $this->belongsTo(PregnancyCategory::class, 'pregnancy_category_id');
    }

    public function indications(): BelongsToMany
    {
        return $this->belongsToMany(Indication::class, 'generic_indication')
            ->withPivot('type')
            ->withTimestamps();
    }

    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class);
    }
}
