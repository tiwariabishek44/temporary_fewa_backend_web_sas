<?php

namespace App\Models;

use App\Services\Medicines\MarketBusinessResolver;
use App\Support\Availability\BusinessRef;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A company is a CATALOG record — the maker of a brand. It may exist with no
 * real business behind it, and most will: 258 are seeded from DIMS and will
 * never be claimed.
 *
 * `business_listing_id` + `business_listing_source` are the IDENTITY LINK, set
 * when a CompanyClaim is approved (or when an admin links directly, bypassing
 * the queue). They are an unconstrained PAIR, not an FK: NCDA runs the
 * `ncda_business_listings` fork, so an id alone cannot say which directory table
 * it points at. Always read them through businessRef().
 */
class Company extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'country',
        'is_active',
        'business_listing_id',
        'business_listing_source',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class);
    }

    /** @return HasMany<CompanyClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(CompanyClaim::class);
    }

    /**
     * Whether a real business has been recognised as this company.
     *
     * BOTH halves must be present: a stray id with no source is not a link, it
     * is corruption, and treating it as one would resolve against the wrong
     * directory table.
     */
    public function isClaimed(): bool
    {
        return $this->business_listing_id !== null && $this->business_listing_source !== null;
    }

    /**
     * The linked business, resolved through the source adapter — or null when
     * unclaimed, or when the listing has since been deleted.
     */
    public function businessRef(): ?BusinessRef
    {
        return app(MarketBusinessResolver::class)
            ->find($this->business_listing_source, $this->business_listing_id);
    }
}
