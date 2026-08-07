<?php

namespace App\Models;

use Stancl\Tenancy\Database\Models\Domain as BaseDomain;

class Domain extends BaseDomain
{
    protected $casts = [
        'is_primary' => 'boolean',
        'is_verified' => 'boolean',
        'verified_at' => 'datetime',
    ];

    /**
     * True when the domain may serve as the canonical (primary) host: it must
     * be verified AND have an active TLS certificate. Subdomains are seeded as
     * verified + ssl active, so they always qualify; custom domains must earn
     * both flags through DNS verification + host-side cert provisioning.
     */
    public function isCanonicalEligible(): bool
    {
        return $this->is_verified && $this->ssl_status === 'active';
    }
}
