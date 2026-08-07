<?php

namespace App\Models\Concerns;

use App\Models\Address;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Gives a subject (Member, MembershipRequest, User) its permanent and temporary
 * address.
 *
 * `permanentAddress` / `temporaryAddress` are declared as MorphOne RELATIONS,
 * not accessors, on purpose:
 *
 *   $member->permanentAddress            → ?Address   (what the callers use)
 *   $member->permanentAddress()          → MorphOne   (constrain it further)
 *   Member::with('permanentAddress')     → eager-loadable, so a members table
 *                                          rendering 500 addresses costs 1 query
 *                                          instead of 500.
 *
 * An accessor would satisfy the first line and quietly N+1 the third.
 */
trait HasAddresses
{
    /** @return MorphMany<Address, $this> */
    public function addresses(): MorphMany
    {
        return $this->morphMany(Address::class, 'addressable');
    }

    /** @return MorphOne<Address, $this> */
    public function permanentAddress(): MorphOne
    {
        return $this->morphOne(Address::class, 'addressable')
            ->where('kind', Address::KIND_PERMANENT);
    }

    /** @return MorphOne<Address, $this> */
    public function temporaryAddress(): MorphOne
    {
        return $this->morphOne(Address::class, 'addressable')
            ->where('kind', Address::KIND_TEMPORARY);
    }

    /**
     * The address of a given kind, or null. Handy where the kind is a variable
     * (the picker loops over AddressConfig::kindsFor()).
     */
    public function addressOfKind(string $kind): ?Address
    {
        if ($this->relationLoaded('addresses')) {
            return $this->addresses->firstWhere('kind', $kind);
        }

        return $this->addresses()->where('kind', $kind)->first();
    }
}
