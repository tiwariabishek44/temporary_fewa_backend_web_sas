<?php

declare(strict_types=1);

namespace App\Services\Domains;

use App\Models\Domain;
use Illuminate\Support\Str;

/**
 * Verifies tenant ownership of a custom domain via DNS before it is allowed to
 * become the canonical (primary) host.
 *
 * Two independent proofs are accepted (EITHER passes):
 *   1. TXT proof  — a TXT record at `_fewaoms-verify.<domain>` whose value
 *      contains `fewaoms-verify=<token>`. Works the instant the tenant adds the
 *      record, even before they repoint the apex/A record at our server, so it
 *      is the recommended path shown first in the UI.
 *   2. A-record proof — the domain's A record already resolves to our server IP
 *      (config `custom_domain.server_ip`). Useful once the tenant has fully cut
 *      DNS over; confirms traffic will actually reach us.
 *
 * NOTE: This is APP-LAYER verification of *ownership/pointing* only. It does NOT
 * provision TLS — see config/custom_domain.php and docs/50-ops/custom-domains.md
 * for the separate certbot/Cloudflare ops step that flips ssl_status to 'active'.
 */
class DomainVerificationService
{
    /** DNS label prefixed to the domain for the TXT challenge. */
    public const TXT_HOST_PREFIX = '_fewaoms-verify';

    /** Value prefix inside the TXT record: `fewaoms-verify=<token>`. */
    public const TXT_VALUE_PREFIX = 'fewaoms-verify=';

    public function __construct(private readonly DnsResolver $resolver) {}

    /**
     * Ensure the domain has a verification token, generating one if absent.
     */
    public function ensureToken(Domain $domain): string
    {
        if (empty($domain->verification_token)) {
            $domain->forceFill(['verification_token' => Str::lower(Str::random(40))])->save();
        }

        return (string) $domain->verification_token;
    }

    /**
     * The exact TXT record name the tenant must create.
     */
    public function txtRecordHost(Domain $domain): string
    {
        return self::TXT_HOST_PREFIX.'.'.$domain->domain;
    }

    /**
     * The exact TXT record value the tenant must publish.
     */
    public function txtRecordValue(Domain $domain): string
    {
        return self::TXT_VALUE_PREFIX.$this->ensureToken($domain);
    }

    /**
     * Attempt verification. On success, flips is_verified=true and stamps
     * verified_at; on failure leaves the domain untouched. Returns the result.
     */
    public function verify(Domain $domain): bool
    {
        if ($this->passesTxt($domain) || $this->passesARecord($domain)) {
            $domain->forceFill([
                'is_verified' => true,
                'verified_at' => now(),
            ])->save();

            return true;
        }

        return false;
    }

    private function passesTxt(Domain $domain): bool
    {
        $expected = self::TXT_VALUE_PREFIX.$this->ensureToken($domain);
        $records = $this->resolver->txt($this->txtRecordHost($domain));

        foreach ($records as $value) {
            // TXT values can be split into multiple quoted strings; normalise
            // whitespace and look for our token anywhere in the joined value.
            if (str_contains(str_replace(['"', ' '], '', $value), str_replace(' ', '', $expected))) {
                return true;
            }
        }

        return false;
    }

    private function passesARecord(Domain $domain): bool
    {
        $serverIp = (string) config('custom_domain.server_ip', '');

        if ($serverIp === '') {
            return false;
        }

        return in_array($serverIp, $this->resolver->a($domain->domain), true);
    }
}
