<?php

declare(strict_types=1);

namespace App\Services\Domains;

/**
 * Production DnsResolver backed by PHP's dns_get_record(). Network/DNS errors
 * are swallowed and surfaced as empty arrays so verification simply "fails"
 * rather than throwing — the caller decides what an empty result means.
 */
class PhpDnsResolver implements DnsResolver
{
    public function txt(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT);

        if ($records === false) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (array $r): string => (string) ($r['txt'] ?? ''),
            $records,
        )));
    }

    public function a(string $host): array
    {
        $records = @dns_get_record($host, DNS_A);

        if ($records === false) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (array $r): string => (string) ($r['ip'] ?? ''),
            $records,
        )));
    }
}
