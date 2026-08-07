<?php

declare(strict_types=1);

namespace Tests\Feature\SubOrgs;

use App\Models\ModuleSector;
use App\Models\SubOrg;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Phase E (docs/superpowers/plans/2026-07-06-suborgs-phaseE-wildcard-tls.md
 * §4.1): `suborgs:list-pending-wildcard-tls` is the app-side half of the
 * wildcard-TLS pipeline — it lists every tenant that (a) has the `suborgs`
 * module installed AND (b) has >=1 live nested sub-org host (a central
 * `domains` row with a non-null `sub_org_id`). The host-side poller
 * (`suborg-tls-watch.sh`, not part of this task) consumes this list and runs
 * `provision-suborg-wildcard-tls.sh <tenant>` per entry; that script is
 * idempotent (skips a tenant whose cert is already valid >30d), so this
 * command intentionally does NOT try to know cert state itself — it only
 * answers "which tenants are candidates for a wildcard".
 *
 * Output contract (mirrors ListPendingTlsDomainsCommand's `domains:list-
 * pending-tls`): a JSON array of `{"tenant": "<slug>", "wildcard":
 * "*.<slug>.<app.domain>"}` objects, one per candidate tenant.
 *
 * Mirrors SeedSubOrgsPermissionsOnInstallTest for the module-sector pivot
 * guard + ModuleStateService::setInstalled() idiom, and
 * InitializeTenancyByNestedHostTest for creating a live SubOrg inside
 * `$tenant->run()` (sub_orgs is a tenant-DB table; SubOrgObserver::created()
 * auto-registers the central `domains` row with `sub_org_id` set).
 */
class ListPendingWildcardTlsCommandTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
        config(['app.domain' => 'fewaoms.com']);
    }

    private function pendingRows(): array
    {
        Artisan::call('suborgs:list-pending-wildcard-tls');

        return json_decode(trim(Artisan::output()), true) ?? [];
    }

    private function enableSuborgsModule(\App\Models\Tenant $tenant): void
    {
        // Mirrors SeedSubOrgsPermissionsOnInstallTest: the sector guard in
        // ModuleStateService::setInstalled() requires the module_sector
        // pivot row to exist even though the manifest lists
        // default_sectors: ['*'].
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $tenant->sector_id, 'module_key' => 'suborgs'],
            ['override_default_install' => null, 'sort_order' => 0]
        );

        app(ModuleStateService::class)->setInstalled($tenant, 'suborgs', true);
    }

    private function createLiveSubOrg(\App\Models\Tenant $tenant, string $slug = 'ktm'): void
    {
        // max_suborgs defaults to 0 (suborgs disabled) per the P0 migration;
        // SubOrgObserver::creating() enforces this cap, so it must be raised
        // before a SubOrg can be created at all.
        if ((int) $tenant->max_suborgs < 1) {
            $tenant->update(['max_suborgs' => 5]);
        }

        $tenant->run(function () use ($slug) {
            DB::table('sub_orgs')->delete();

            SubOrg::create([
                'slug' => $slug,
                'name_en' => ucfirst($slug).' Branch',
                'status' => 'active',
            ]);
        });
    }

    public function test_includes_tenant_with_module_enabled_and_a_live_suborg(): void
    {
        $tenant = $this->createTestTenant('acme');
        $this->enableSuborgsModule($tenant);
        $this->createLiveSubOrg($tenant, 'ktm');

        $rows = $this->pendingRows();

        $this->assertCount(1, $rows);
        $this->assertSame('acme', $rows[0]['tenant']);
        $this->assertSame('*.acme.fewaoms.com', $rows[0]['wildcard']);
    }

    public function test_excludes_tenant_with_module_enabled_but_no_live_suborg(): void
    {
        $tenant = $this->createTestTenant('acme');
        $this->enableSuborgsModule($tenant);

        $this->assertSame([], $this->pendingRows());
    }

    public function test_excludes_tenant_with_live_suborg_but_module_off(): void
    {
        $tenant = $this->createTestTenant('acme');
        // Module never installed for this tenant — only create the live
        // suborg (still auto-registers the central domains row via the
        // observer regardless of the module install flag).
        $this->createLiveSubOrg($tenant, 'ktm');

        $this->assertSame([], $this->pendingRows());
    }

    public function test_excludes_tenant_after_its_only_suborg_is_deleted(): void
    {
        $tenant = $this->createTestTenant('acme');
        $this->enableSuborgsModule($tenant);
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();

            $subOrg = SubOrg::create([
                'slug' => 'ktm',
                'name_en' => 'Ktm Branch',
                'status' => 'active',
            ]);
            $subOrg->delete();
        });

        $this->assertSame([], $this->pendingRows());
    }

    public function test_lists_multiple_candidate_tenants_sorted_by_slug(): void
    {
        $zenith = $this->createTestTenant('zenith');
        $this->enableSuborgsModule($zenith);
        $this->createLiveSubOrg($zenith, 'jp');

        $acme = $this->createTestTenant('acme');
        $this->enableSuborgsModule($acme);
        $this->createLiveSubOrg($acme, 'ktm');

        $rows = $this->pendingRows();

        $this->assertCount(2, $rows);
        $this->assertSame(['acme', 'zenith'], array_column($rows, 'tenant'));
    }
}
