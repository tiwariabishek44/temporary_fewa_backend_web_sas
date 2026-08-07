<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\Tenant;
use App\Models\TenantLegalDocument;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Backfill command `tenants:seed-legal-docs`:
 *   - fills empty tenants with the rendered template bodies,
 *   - skips a type that already has an authored body,
 *   - --force overwrites authored bodies,
 *   - --tenant=ID scopes to a single tenant.
 */
class SeedTenantLegalDocsCommandTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_command_seeds_empty_tenant_documents(): void
    {
        $tenant = $this->createTestTenant('cmdco');

        $this->artisan('tenants:seed-legal-docs')
            ->assertExitCode(0);

        foreach (TenantLegalDocument::TYPES as $type) {
            $this->assertNotNull(TenantLegalDocument::bodyFor($tenant->getKey(), $type));
        }
    }

    public function test_command_skips_authored_body_without_force(): void
    {
        $tenant = $this->createTestTenant('cmdco');
        TenantLegalDocument::create([
            'tenant_id' => $tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'body' => '<p>Authored — keep me.</p>',
        ]);

        $this->artisan('tenants:seed-legal-docs')->assertExitCode(0);

        // Privacy left intact; terms now filled.
        $this->assertSame(
            '<p>Authored — keep me.</p>',
            TenantLegalDocument::bodyFor($tenant->getKey(), TenantLegalDocument::TYPE_PRIVACY),
        );
        $this->assertNotNull(TenantLegalDocument::bodyFor($tenant->getKey(), TenantLegalDocument::TYPE_TERMS));
    }

    public function test_command_force_overwrites_authored_body(): void
    {
        $tenant = $this->createTestTenant('cmdco');
        TenantLegalDocument::create([
            'tenant_id' => $tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'body' => '<p>Old authored — replace me.</p>',
        ]);

        $this->artisan('tenants:seed-legal-docs', ['--force' => true])
            ->assertExitCode(0);

        $body = TenantLegalDocument::bodyFor($tenant->getKey(), TenantLegalDocument::TYPE_PRIVACY);
        $this->assertStringNotContainsString('Old authored', (string) $body);
        $this->assertStringContainsString('Privacy Policy', (string) $body);
    }

    public function test_command_scopes_to_a_single_tenant_via_option(): void
    {
        $target = $this->createTestTenant('targetco');
        $other = $this->createTestTenant('otherco');

        $this->artisan('tenants:seed-legal-docs', ['--tenant' => $target->getKey()])
            ->assertExitCode(0);

        // Target seeded …
        $this->assertNotNull(TenantLegalDocument::bodyFor($target->getKey(), TenantLegalDocument::TYPE_PRIVACY));
        // … the other tenant untouched.
        $this->assertNull(TenantLegalDocument::bodyFor($other->getKey(), TenantLegalDocument::TYPE_PRIVACY));
    }

    public function test_command_is_idempotent_on_rerun(): void
    {
        $tenant = $this->createTestTenant('cmdco');

        $this->artisan('tenants:seed-legal-docs')->assertExitCode(0);
        $this->artisan('tenants:seed-legal-docs')->assertExitCode(0);

        $this->assertSame(2, TenantLegalDocument::query()
            ->where('tenant_id', $tenant->getKey())->count());
    }
}
