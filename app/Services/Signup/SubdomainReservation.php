<?php

namespace App\Services\Signup;

use App\Models\Domain;
use App\Models\SignupRequest;
use App\Support\SubOrgs\ReservedLabelGuard;
use Illuminate\Support\Carbon;

/**
 * Authoritative answer to "is this subdomain available?"
 *
 * Walks the same checks both the form-side validator and the back-end
 * controller need: format → blocklist → committed domains → live signup
 * holds. Centralised so the rules can't drift between the two callers.
 */
class SubdomainReservation
{
    public const AVAILABLE = 'available';

    public const RESERVED = 'reserved';

    public const TAKEN = 'taken';

    public const HELD = 'held';

    public const INVALID = 'invalid';

    public function status(string $candidate, ?string $ignoreSignupRequestId = null): string
    {
        $candidate = strtolower(trim($candidate));

        if (! $this->isFormatValid($candidate)) {
            return self::INVALID;
        }

        if ($this->isReservedWord($candidate)) {
            return self::RESERVED;
        }

        if ($this->isCommittedDomain($candidate)) {
            return self::TAKEN;
        }

        if ($this->isHeldByOtherSignup($candidate, $ignoreSignupRequestId)) {
            return self::HELD;
        }

        return self::AVAILABLE;
    }

    public function isAvailable(string $candidate, ?string $ignoreSignupRequestId = null): bool
    {
        return $this->status($candidate, $ignoreSignupRequestId) === self::AVAILABLE;
    }

    public function isFormatValid(string $candidate): bool
    {
        $min = (int) config('signup.subdomain.min_length', 3);
        $max = (int) config('signup.subdomain.max_length', 40);

        if (strlen($candidate) < $min || strlen($candidate) > $max) {
            return false;
        }

        // Lowercase letters, digits, single hyphens (no leading/trailing).
        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $candidate);
    }

    public function isReservedWord(string $candidate): bool
    {
        $blocklist = (array) config('signup.subdomain.blocklist', []);

        return in_array($candidate, array_map('strtolower', $blocklist), true);
    }

    /**
     * True when the candidate is already claimed by a routable central
     * `domains` row -- either its own committed host, OR (security review,
     * Sub-Orgs Phase D pre-merge hardening) the leftmost label of a LIVE
     * sub-org's nested host (e.g. a suborg registered as the full host
     * "uae.acme.fewaoms.com" makes bare candidate "uae" unavailable). A
     * bare-label `where('domain', $candidate)` lookup alone can never see
     * that collision -- the suborg row is stored as the full nested host,
     * not the bare label -- so without this second check the public
     * self-service signup funnel could mint a top-level tenant whose slug
     * collides with a live sub-org's first label, the exact cross-tenant
     * fallback-boot hazard `ReservedLabelGuard` closes on the superadmin
     * side (TenantForm/SubOrgForm, tasks D6/D7).
     */
    protected function isCommittedDomain(string $candidate): bool
    {
        if (Domain::query()->where('domain', $candidate)->exists()) {
            return true;
        }

        return ReservedLabelGuard::tenantSlugCollidesWithSuborg($candidate);
    }

    protected function isHeldByOtherSignup(string $candidate, ?string $ignoreId): bool
    {
        return SignupRequest::query()
            ->where('chosen_subdomain', $candidate)
            ->where('status', SignupRequest::STATUS_PENDING)
            ->where('expires_at', '>', Carbon::now())
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }
}
