<?php

declare(strict_types=1);

namespace App\Services\Domains;

/**
 * Thin abstraction over PHP's DNS functions so domain verification can be
 * exercised in tests without real network lookups. The production binding
 * (PhpDnsResolver) calls dns_get_record(); tests swap in a fake.
 */
interface DnsResolver
{
    /**
     * Return the list of TXT record string values for $host (one entry per
     * record). Returns [] on lookup failure.
     *
     * @return array<int, string>
     */
    public function txt(string $host): array;

    /**
     * Return the list of A-record IPv4 addresses for $host. Returns [] on
     * lookup failure.
     *
     * @return array<int, string>
     */
    public function a(string $host): array;
}
