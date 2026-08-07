<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domains;

use App\Models\Domain;
use App\Services\Domains\DnsResolver;
use App\Services\Domains\DomainVerificationService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class DomainVerificationServiceTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private function customDomain(string $domain = 'club.example.org'): Domain
    {
        $tenant = $this->createTestTenant('verifyt');

        return Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => $domain,
            'is_primary' => false,
            'is_verified' => false,
            'verification_token' => 'tok_abc123',
            'ssl_status' => 'pending',
        ]);
    }

    public function test_passes_when_txt_record_contains_expected_token(): void
    {
        $domain = $this->customDomain();

        $resolver = new class implements DnsResolver
        {
            public function txt(string $host): array
            {
                return ['fewaoms-verify=tok_abc123'];
            }

            public function a(string $host): array
            {
                return [];
            }
        };

        $service = new DomainVerificationService($resolver);

        $this->assertTrue($service->verify($domain));
        $this->assertTrue($domain->fresh()->is_verified);
        $this->assertNotNull($domain->fresh()->verified_at);
    }

    public function test_passes_when_a_record_points_to_server_ip(): void
    {
        config(['custom_domain.server_ip' => '203.0.113.10']);
        $domain = $this->customDomain();

        $resolver = new class implements DnsResolver
        {
            public function txt(string $host): array
            {
                return ['unrelated'];
            }

            public function a(string $host): array
            {
                return ['203.0.113.10'];
            }
        };

        $service = new DomainVerificationService($resolver);

        $this->assertTrue($service->verify($domain));
        $this->assertTrue($domain->fresh()->is_verified);
    }

    public function test_fails_when_neither_txt_nor_a_record_matches(): void
    {
        config(['custom_domain.server_ip' => '203.0.113.10']);
        $domain = $this->customDomain();

        $resolver = new class implements DnsResolver
        {
            public function txt(string $host): array
            {
                return ['fewaoms-verify=wrong'];
            }

            public function a(string $host): array
            {
                return ['198.51.100.1'];
            }
        };

        $service = new DomainVerificationService($resolver);

        $this->assertFalse($service->verify($domain));
        $this->assertFalse($domain->fresh()->is_verified);
        $this->assertNull($domain->fresh()->verified_at);
    }

    public function test_txt_record_is_checked_on_the_verify_subdomain(): void
    {
        $domain = $this->customDomain('shop.example.com');

        $resolver = new class implements DnsResolver
        {
            public array $queried = [];

            public function txt(string $host): array
            {
                $this->queried[] = $host;

                return ['fewaoms-verify=tok_abc123'];
            }

            public function a(string $host): array
            {
                return [];
            }
        };

        $service = new DomainVerificationService($resolver);
        $service->verify($domain);

        $this->assertContains('_fewaoms-verify.shop.example.com', $resolver->queried);
    }

    public function test_generate_token_creates_a_persistent_token_when_missing(): void
    {
        $tenant = $this->createTestTenant('verifyt');
        $domain = Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'notoken.example.org',
            'is_primary' => false,
            'is_verified' => false,
            'verification_token' => null,
            'ssl_status' => 'pending',
        ]);

        $token = (new DomainVerificationService(new class implements DnsResolver
        {
            public function txt(string $host): array
            {
                return [];
            }

            public function a(string $host): array
            {
                return [];
            }
        }))->ensureToken($domain);

        $this->assertNotEmpty($token);
        $this->assertSame($token, $domain->fresh()->verification_token);
    }
}
