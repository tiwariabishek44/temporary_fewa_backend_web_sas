<?php

declare(strict_types=1);

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Tenants\DomainsPane;
use App\Models\Domain;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Services\Domains\DnsResolver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Exercises the superadmin Domains pane state machine: link → DNS verify →
 * (ops-side TLS) → active. DNS lookups are stubbed via a fake DnsResolver
 * bound into the container.
 */
class DomainsPaneTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class]);

        $this->tenant = Tenant::create([
            'id' => 'acme',
            'name' => 'Acme',
            'slug' => 'acme',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'status' => 'active',
        ]);

        $admin = SuperadminUser::create([
            'name' => 'Sup',
            'email' => 'sup@b.c',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    private function fakeResolver(array $txt = [], array $a = []): void
    {
        $this->app->bind(DnsResolver::class, fn () => new class($txt, $a) implements DnsResolver
        {
            public function __construct(private array $txt, private array $a) {}

            public function txt(string $host): array
            {
                return $this->txt;
            }

            public function a(string $host): array
            {
                return $this->a;
            }
        });
    }

    public function test_initial_render_shows_link_form_when_no_custom_domain(): void
    {
        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->assertSee('Custom Domain')
            ->assertSee('Link Custom Domain')
            ->assertSet('newDomain', '');
    }

    public function test_link_custom_domain_creates_primary_pending_row_with_token(): void
    {
        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->set('newDomain', 'example.com')
            ->call('linkCustomDomain');

        $row = Domain::where('tenant_id', $this->tenant->id)->where('domain', 'example.com')->first();

        $this->assertNotNull($row);
        $this->assertTrue((bool) $row->is_primary);
        $this->assertFalse((bool) $row->is_verified);
        $this->assertSame('pending', $row->ssl_status);
        $this->assertNotEmpty($row->verification_token);
    }

    public function test_link_rejects_a_second_custom_domain_until_first_is_unlinked(): void
    {
        // The DB assertion is the contract; session-flash assertions are
        // unreliable in this local test env (cf. TenantDetailThemeTabTest).
        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => 'first.com',
            'is_primary' => true,
            'is_verified' => false,
            'ssl_status' => 'pending',
        ]);

        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->set('newDomain', 'second.com')
            ->call('linkCustomDomain');

        $this->assertDatabaseMissing('domains', [
            'tenant_id' => $this->tenant->id,
            'domain' => 'second.com',
        ], 'central');
    }

    public function test_link_validates_domain_format(): void
    {
        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->set('newDomain', 'not_a_domain')
            ->call('linkCustomDomain')
            ->assertHasErrors(['newDomain']);

        $this->assertDatabaseMissing('domains', [
            'tenant_id' => $this->tenant->id,
            'domain' => 'not_a_domain',
        ], 'central');
    }

    public function test_pending_dns_stage_renders_dns_instructions(): void
    {
        config(['custom_domain.server_ip' => '203.0.113.10']);

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => 'example.com',
            'is_primary' => true,
            'is_verified' => false,
            'ssl_status' => 'pending',
            'verification_token' => 'tok_xyz',
        ]);

        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->assertSee('example.com')
            ->assertSee('Verify DNS')
            ->assertSee('203.0.113.10')              // A-record target
            ->assertSee('_fewaoms-verify.example.com') // TXT host
            ->assertSee('fewaoms-verify=tok_xyz');    // TXT value
    }

    public function test_verify_flips_is_verified_when_txt_record_matches(): void
    {
        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => 'example.com',
            'is_primary' => true,
            'is_verified' => false,
            'ssl_status' => 'pending',
            'verification_token' => 'tok_xyz',
        ]);

        $this->fakeResolver(txt: ['fewaoms-verify=tok_xyz']);

        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->call('verifyDns');

        $this->assertDatabaseHas('domains', [
            'tenant_id' => $this->tenant->id,
            'domain' => 'example.com',
            'is_verified' => 1,
        ], 'central');
    }

    public function test_verify_leaves_is_verified_false_when_dns_not_propagated(): void
    {
        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => 'example.com',
            'is_primary' => true,
            'is_verified' => false,
            'ssl_status' => 'pending',
            'verification_token' => 'tok_xyz',
        ]);

        $this->fakeResolver(txt: ['unrelated'], a: ['10.0.0.1']);

        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->call('verifyDns');

        $this->assertDatabaseHas('domains', [
            'tenant_id' => $this->tenant->id,
            'domain' => 'example.com',
            'is_verified' => 0,
        ], 'central');
    }

    public function test_provisioning_stage_shows_when_verified_but_ssl_pending(): void
    {
        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => 'example.com',
            'is_primary' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'pending',
            'verification_token' => 'tok_xyz',
        ]);

        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->assertSee('issuing a Let')      // "issuing a Let's Encrypt certificate"
            ->assertSee('Refresh status');
    }

    public function test_active_stage_announces_permanent_redirect(): void
    {
        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => 'example.com',
            'is_primary' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'active',
            'verification_token' => 'tok_xyz',
        ]);

        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->assertSee('301-redirected')
            ->assertSee('example.com');
    }

    public function test_unlink_deletes_the_row(): void
    {
        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => 'example.com',
            'is_primary' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'active',
            'verification_token' => 'tok_xyz',
        ]);

        Livewire::test(DomainsPane::class, ['tenant' => $this->tenant])
            ->call('unlinkCustomDomain');

        $this->assertDatabaseMissing('domains', [
            'tenant_id' => $this->tenant->id,
            'domain' => 'example.com',
        ], 'central');
    }
}
