<?php

namespace Tests\Feature\I18n;

use App\Models\SubOrg;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `sub_orgs` (base: name).
 *
 * `sub_orgs.name` feeds `orderBy('name_en')`/search across the app (the sub-org
 * switcher, SubOrgTable, every CMS share picker), so this suite proves the
 * generated `name_en` column stays indexed and byte-identical for en/ne.
 *
 * SubOrgObserver enforces the central `tenants.max_suborgs` cap at create, so
 * every test runs inside a real tenant context (CreatesTenant) with a generous
 * cap — mirroring the existing *SubOrgScopingTest suites.
 */
class SubOrgHybridJsonTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        EventFacade::fake([TenantCreated::class, TenantDeleted::class]);
    }

    /**
     * Run the callback inside a tenant context whose max_suborgs cap is high
     * enough for the test, clearing any leftover sub_orgs first.
     */
    private function inTenant(callable $callback, int $cap = 50): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => $cap]);
        $tenant->run(function () use ($callback) {
            DB::table('sub_orgs')->delete();
            $callback();
        });
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $this->inTenant(function () {
            $subOrg = SubOrg::create([
                'slug' => 'uae',
                'name' => ['en' => 'UAE Chapter', 'ne' => 'यूएई च्याप्टर', 'ko' => '아랍에미리트'],
                'status' => 'active',
            ]);

            $this->assertDatabaseHas('sub_orgs', [
                'id' => $subOrg->id,
                'name_en' => 'UAE Chapter',
                'name_ne' => 'यूएई च्याप्टर',
                'name_ko' => '아랍에미리트',
            ]);

            $fresh = $subOrg->fresh();
            $this->assertSame('UAE Chapter', $fresh->name_en);
            $this->assertSame('यूएई च्याप्टर', $fresh->name_ne);
            $this->assertSame('아랍에미리트', $fresh->name_ko);
        });
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $this->inTenant(function () {
            // Existing code (SubOrgForm, tests, seeders) writes name_en/name_ne.
            $subOrg = SubOrg::create([
                'slug' => 'jpn',
                'name_en' => 'Japan',
                'name_ne' => 'जापान',
                'status' => 'active',
            ]);

            $this->assertSame('Japan', $subOrg->name_en);
            $this->assertSame(['en' => 'Japan', 'ne' => 'जापान'], $subOrg->translations('name'));

            $fresh = $subOrg->fresh();
            $this->assertSame('Japan', $fresh->name_en);
            $this->assertSame('जापान', $fresh->name_ne);
        });
    }

    public function test_localized_helper_resolves_with_fallback(): void
    {
        $this->inTenant(function () {
            $subOrg = SubOrg::create(['slug' => 'ktm', 'name' => ['en' => 'Kathmandu', 'ne' => 'काठमाडौं'], 'status' => 'active']);

            App::setLocale('ne');
            $this->assertSame('काठमाडौं', $subOrg->localized('name'));

            App::setLocale('en');
            $this->assertSame('Kathmandu', $subOrg->localized('name'));

            // en-only sub-org falls back to en under ne locale.
            $enOnly = SubOrg::create(['slug' => 'pkr', 'name' => ['en' => 'Pokhara'], 'status' => 'active']);
            App::setLocale('ne');
            $this->assertSame('Pokhara', $enOnly->localized('name'));
        });
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $this->inTenant(function () {
            $subOrg = SubOrg::create(['slug' => 'seoul', 'name' => ['en' => 'Seoul', 'ne' => 'सियोल'], 'status' => 'active']);

            $this->assertNull($subOrg->fresh()->name_ko);

            $subOrg->setTranslations('name', ['ko' => '서울'])->save();

            $this->assertSame('서울', $subOrg->fresh()->name_ko);
            $this->assertSame('Seoul', $subOrg->fresh()->name_en);
            $this->assertSame('सियोल', $subOrg->fresh()->name_ne);
        });
    }

    public function test_migration_produced_generated_columns(): void
    {
        $this->inTenant(function () {
            $generated = collect(DB::select(
                "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sub_orgs'
                   AND EXTRA LIKE '%GENERATED%'"
            ))->pluck('EXTRA', 'COLUMN_NAME');

            foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
                $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
                $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
            }
        });
    }

    public function test_name_en_is_indexed_and_orderable(): void
    {
        $this->inTenant(function () {
            $index = collect(DB::select("SHOW INDEX FROM sub_orgs WHERE Key_name = 'sub_orgs_name_en_idx'"));
            $this->assertTrue($index->isNotEmpty(), 'sub_orgs_name_en_idx should exist on the generated name_en column');

            SubOrg::create(['slug' => 'z', 'name' => ['en' => 'Zulu'], 'status' => 'active']);
            SubOrg::create(['slug' => 'a', 'name' => ['en' => 'Alpha'], 'status' => 'active']);
            SubOrg::create(['slug' => 'm', 'name' => ['en' => 'Mike'], 'status' => 'active']);

            $ordered = SubOrg::query()->orderBy('name_en')->pluck('name_en')->all();
            $this->assertSame(['Alpha', 'Mike', 'Zulu'], $ordered);

            // Planner uses the generated index for a prefix search.
            $plan = collect(DB::select("EXPLAIN SELECT id FROM sub_orgs WHERE name_en LIKE 'Al%'"))
                ->map(fn ($r) => (array) $r)
                ->flatMap(fn ($r) => array_values($r))
                ->implode(' ');
            $this->assertStringContainsString('sub_orgs_name_en_idx', $plan, "EXPLAIN should reference the index; got: {$plan}");
        });
    }

    public function test_not_null_base_without_en_throws_clear_exception(): void
    {
        $this->inTenant(function () {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

            SubOrg::create(['slug' => 'bad', 'name' => ['ne' => 'नाम मात्र'], 'status' => 'active']);
        });
    }

    public function test_json_base_hidden_from_serialization(): void
    {
        $this->inTenant(function () {
            $subOrg = SubOrg::create(['slug' => 'ser', 'name' => ['en' => 'Serialize'], 'status' => 'active'])->fresh();

            $array = $subOrg->toArray();
            $this->assertArrayNotHasKey('name', $array, 'name JSON base must be hidden from toArray()');
            $this->assertArrayHasKey('name_en', $array);
            $this->assertSame('Serialize', $array['name_en']);
        });
    }
}
