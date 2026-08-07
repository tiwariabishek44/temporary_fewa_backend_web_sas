<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Domains;

use App\Models\Domain;
use App\Support\Domains\CanonicalHost;
use Tests\TestCase;

class CanonicalHostTest extends TestCase
{
    private function domain(array $attrs): Domain
    {
        return (new Domain)->forceFill(array_merge([
            'domain' => 'acme',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ], $attrs));
    }

    public function test_subdomain_label_is_suffixed_with_base_domain(): void
    {
        $d = $this->domain(['domain' => 'acme']);

        $this->assertSame('acme.oms.saas', CanonicalHost::hostFor($d, 'oms.saas'));
    }

    public function test_verified_active_custom_domain_used_verbatim(): void
    {
        $d = $this->domain(['domain' => 'club.example.org']);

        $this->assertSame('club.example.org', CanonicalHost::hostFor($d, 'oms.saas'));
    }

    public function test_unverified_custom_domain_still_served_on_its_host(): void
    {
        $d = $this->domain(['domain' => 'club.example.org', 'is_verified' => false]);

        $this->assertSame('club.example.org', CanonicalHost::hostFor($d, 'oms.saas'));
    }

    public function test_base_url_drops_standard_port_and_uses_scheme(): void
    {
        $d = $this->domain(['domain' => 'club.example.org']);

        $this->assertSame('https://club.example.org', CanonicalHost::baseUrlFor($d, 'https', 'oms.saas', 443));
        $this->assertSame('http://acme.oms.saas', CanonicalHost::baseUrlFor($this->domain(['domain' => 'acme']), 'http', 'oms.saas', 80));
    }

    public function test_base_url_keeps_non_standard_dev_port(): void
    {
        $d = $this->domain(['domain' => 'acme']);

        $this->assertSame('http://acme.oms.saas:8000', CanonicalHost::baseUrlFor($d, 'http', 'oms.saas', 8000));
    }
}
