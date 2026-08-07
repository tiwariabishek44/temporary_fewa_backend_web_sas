<?php

declare(strict_types=1);

namespace Tests\Feature\CustomDomain;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ListPendingTlsCommandTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function tenant(string $slug = 'tlst'): Tenant
    {
        return $this->createTestTenant($slug);
    }

    private function pendingRows(): array
    {
        Artisan::call('domains:list-pending-tls');

        return json_decode(trim(Artisan::output()), true) ?? [];
    }

    public function test_includes_verified_custom_domain_without_active_ssl(): void
    {
        $tenant = $this->tenant();

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => false,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'pending',
        ]);

        $rows = $this->pendingRows();

        $this->assertCount(1, $rows);
        $this->assertSame('club.example.org', $rows[0]['domain']);
        $this->assertSame($tenant->id, $rows[0]['tenant_id']);
    }

    public function test_excludes_bare_subdomains_without_a_dot(): void
    {
        $tenant = $this->tenant();

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'tlst',
            'is_primary' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'pending',
        ]);

        $this->assertSame([], $this->pendingRows());
    }

    public function test_excludes_unverified_custom_domains(): void
    {
        $tenant = $this->tenant();

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => false,
            'is_verified' => false,
            'ssl_status' => 'pending',
        ]);

        $this->assertSame([], $this->pendingRows());
    }

    public function test_excludes_domains_already_active(): void
    {
        $tenant = $this->tenant();

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'active',
        ]);

        $this->assertSame([], $this->pendingRows());
    }

    /**
     * De-conflict guard (Phase E, plan §2): a nested sub-org host must NEVER
     * be grabbed by the HTTP-01 poller, even in the hypothetical case it sits
     * `ssl_status='pending'` (in practice SubOrgObserver always writes
     * `ssl_status='active'` for these rows — this proves the query-level
     * guard holds regardless of that write path, so the wildcard DNS-01
     * pipeline never races a redundant per-FQDN HTTP-01 cert for the same
     * host).
     */
    public function test_excludes_suborg_hosts_even_when_marked_pending(): void
    {
        $tenant = $this->tenant();

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'ktm.acme.fewaoms.com',
            'sub_org_id' => 1,
            'is_primary' => false,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'pending',
        ]);

        $this->assertSame([], $this->pendingRows());
    }

    /**
     * Companion to the guard above: a normal (non-suborg) pending custom
     * domain sitting alongside a suborg host in the same batch is still
     * returned — the filter excludes suborg rows specifically, not
     * everything.
     */
    public function test_includes_normal_pending_domain_alongside_an_excluded_suborg_host(): void
    {
        $tenant = $this->tenant();

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => false,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'pending',
        ]);

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'ktm.acme.fewaoms.com',
            'sub_org_id' => 1,
            'is_primary' => false,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'pending',
        ]);

        $rows = $this->pendingRows();

        $this->assertCount(1, $rows);
        $this->assertSame('club.example.org', $rows[0]['domain']);
    }
}
