<?php

declare(strict_types=1);

namespace Tests\Feature\CustomDomain;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ActivateTlsCommandTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function tenant(string $slug = 'acttls'): Tenant
    {
        return $this->createTestTenant($slug);
    }

    public function test_activate_sets_ssl_status_active_for_verified_domain(): void
    {
        $tenant = $this->tenant();
        $domain = Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => false,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'pending',
        ]);

        $this->artisan('domains:activate-tls', ['domain' => 'club.example.org'])
            ->assertExitCode(0);

        $this->assertSame('active', $domain->fresh()->ssl_status);
    }

    public function test_activate_refuses_unverified_domain(): void
    {
        $tenant = $this->tenant();
        $domain = Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => false,
            'is_verified' => false,
            'ssl_status' => 'pending',
        ]);

        $this->artisan('domains:activate-tls', ['domain' => 'club.example.org'])
            ->assertExitCode(1);

        $this->assertSame('pending', $domain->fresh()->ssl_status);
    }

    public function test_activate_fails_for_unknown_domain(): void
    {
        $this->artisan('domains:activate-tls', ['domain' => 'nope.example.org'])
            ->assertExitCode(1);
    }

    public function test_activate_is_idempotent_when_already_active(): void
    {
        $tenant = $this->tenant();
        $domain = Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => false,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'active',
        ]);

        $this->artisan('domains:activate-tls', ['domain' => 'club.example.org'])
            ->assertExitCode(0);

        $this->assertSame('active', $domain->fresh()->ssl_status);
    }

    public function test_deactivate_reverts_ssl_status_to_pending(): void
    {
        $tenant = $this->tenant();
        $domain = Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => false,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'active',
        ]);

        $this->artisan('domains:deactivate-tls', ['domain' => 'club.example.org'])
            ->assertExitCode(0);

        $this->assertSame('pending', $domain->fresh()->ssl_status);
    }

    public function test_deactivate_fails_for_unknown_domain(): void
    {
        $this->artisan('domains:deactivate-tls', ['domain' => 'nope.example.org'])
            ->assertExitCode(1);
    }
}
