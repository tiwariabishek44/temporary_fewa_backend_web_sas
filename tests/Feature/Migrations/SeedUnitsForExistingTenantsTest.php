<?php

namespace Tests\Feature\Migrations;

use App\Models\Unit;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * `2026_07_21_120000_seed_units_for_existing_tenants` — the backfill that closes
 * the 4th occurrence of the install-only seeder trap for `UnitSeeder`.
 *
 * Production evidence this repairs: `tenantncda` had 1,853 generics, 260
 * companies, 16 definitions — and 0 units.
 *
 * WHY 0, precisely — the earlier draft of this comment got it wrong and the
 * error matters. UnitSeeder is referenced from exactly one place, `DatabaseSeeder`,
 * and DatabaseSeeder does NOT run at provisioning: `ProvisionTenantJob::stepSeedAppData()`
 * seeds from a `SeedTemplate`, and `DatabaseSeeder` is reachable only through
 * `tenants:seed`, which nothing calls. So UnitSeeder had effectively never run
 * for ANY tenant, new or old — do not read this suite as evidence that new
 * tenants were already covered. What covers them now is the paired provisioning
 * step `ProvisionTenantJob::stepSeedUnits()`; this migration covers the existing
 * fleet, and the two are safe to both fire (upsert by slug).
 *
 * The migration is driven directly (`require` → `up()`), the pattern
 * MedicineFormsPackSizesToUnitsRestartTest already uses. `tenancy()->initialized`
 * is flipped by hand rather than by really initialising a tenant: the guard is
 * the only thing that reads it, the test database IS the tenant connection, and
 * a real initialisation would repoint the connection at a database that does not
 * exist here.
 */
class SeedUnitsForExistingTenantsTest extends TestCase
{
    use RefreshDatabase;

    private string $migrationPath = 'database/migrations/tenant/2026_07_21_120000_seed_units_for_existing_tenants.php';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    protected function tearDown(): void
    {
        tenancy()->initialized = false;

        parent::tearDown();
    }

    private function runMigration(): void
    {
        (require base_path($this->migrationPath))->up();
    }

    /**
     * THE BUG. A tenant provisioned before Medicine Catalog v2 reaches this
     * migration with an empty `units` table; afterwards it holds the full
     * canonical vocabulary.
     */
    public function test_it_seeds_the_canonical_units_into_a_tenant_that_has_none(): void
    {
        $this->assertSame(0, Unit::query()->count(), 'precondition: the tenant starts with no units');

        tenancy()->initialized = true;
        $this->runMigration();

        $this->assertSame(count(UnitSeeder::UNITS), Unit::query()->count());

        foreach (UnitSeeder::UNITS as $name) {
            $this->assertDatabaseHas('units', ['name' => $name, 'is_active' => true]);
        }

        // The units the owner actually needs to price a brand against.
        $this->assertDatabaseHas('units', ['slug' => 'tablet']);
        $this->assertDatabaseHas('units', ['slug' => 'strip']);
        $this->assertDatabaseHas('units', ['slug' => 'box']);
    }

    /**
     * `tenants:migrate` can be re-run, and a redeploy re-enters every pending
     * migration on a tenant that failed mid-way. A blind insert would raise 1062
     * on `units.slug` forever and brick every migration behind it.
     */
    public function test_running_it_twice_creates_no_duplicates(): void
    {
        tenancy()->initialized = true;

        $this->runMigration();
        $this->runMigration();

        $this->assertSame(count(UnitSeeder::UNITS), Unit::query()->count());
        $this->assertSame(
            count(UnitSeeder::UNITS),
            Unit::query()->distinct()->count('slug'),
            'every unit slug must still be unique after a re-run',
        );
    }

    /**
     * Units are admin-extensible from Brands → Units & Tiers. A backfill that
     * wiped or renamed an admin's own vocabulary would be worse than the bug.
     */
    public function test_it_leaves_admin_added_units_alone(): void
    {
        $custom = Unit::query()->create([
            'name' => 'Pre-filled Syringe',
            'slug' => 'pre-filled-syringe',
            'sort_order' => 99,
            'is_active' => true,
        ]);

        tenancy()->initialized = true;
        $this->runMigration();

        $this->assertDatabaseHas('units', [
            'id' => $custom->id,
            'name' => 'Pre-filled Syringe',
            'slug' => 'pre-filled-syringe',
            'sort_order' => 99,
        ]);
        $this->assertSame(count(UnitSeeder::UNITS) + 1, Unit::query()->count());
    }

    /**
     * THE HONEST LIMIT OF "admin units are untouched". It holds for units an
     * admin ADDED (own slug), and NOT for one of the 13 canonical slugs the
     * admin edited: updateOrCreate() matches on `slug` and then writes `name`,
     * `sort_order` and `is_active`, so a renamed / reordered / deactivated
     * canonical unit is reverted to the seeder's values.
     *
     * This test does not ask for that behaviour to change — matching on `name`
     * instead would insert a second row for the same slug and raise 1062. It
     * pins what actually happens so the comments cannot drift back into
     * claiming the seeder is purely additive, and so that a future change to
     * the upsert payload has to notice it is destroying an admin's label.
     *
     * The `id` is asserted unchanged: that is the property that really matters,
     * because `medicine_prices.unit_id` is a restrictOnDelete FK pointing at it.
     */
    public function test_it_reverts_admin_edits_to_a_canonical_unit(): void
    {
        $edited = Unit::query()->create([
            'name' => 'Tab.',          // renamed by the admin
            'slug' => 'tablet',        // …but still the canonical slug
            'sort_order' => 42,        // …and hand-reordered
            'is_active' => false,      // …and deactivated
        ]);

        tenancy()->initialized = true;
        $this->runMigration();

        $reverted = Unit::query()->where('slug', 'tablet')->firstOrFail();

        // Same ROW — every medicine_prices.unit_id pointing here still resolves.
        $this->assertSame($edited->id, $reverted->id, 'the row must be updated in place, never replaced');
        $this->assertSame(
            1,
            Unit::withTrashed()->where('slug', 'tablet')->count(),
            'and never joined by a second row on the same slug',
        );

        // …but the admin's three edits are gone. This is the real behaviour.
        $this->assertSame('Tablet', $reverted->name, 'a renamed canonical unit is reverted to the seeder name');
        $this->assertSame(
            array_search('Tablet', UnitSeeder::UNITS, true),
            $reverted->sort_order,
            'a hand-set sort_order is reset to the seeder index',
        );
        $this->assertTrue($reverted->is_active, 'a deactivated canonical unit is forced back to active');
    }

    /**
     * A unit an admin soft-deleted must be MATCHED, not resurrected as a second
     * row — `units.slug` is unique, so a seeder that ignored trashed rows would
     * raise 1062 rather than merely creating a duplicate.
     */
    public function test_a_soft_deleted_unit_is_matched_rather_than_duplicated(): void
    {
        tenancy()->initialized = true;
        $this->runMigration();

        Unit::query()->where('slug', 'drop')->firstOrFail()->delete();
        $this->assertSoftDeleted('units', ['slug' => 'drop']);

        $this->runMigration();

        $this->assertSame(
            1,
            Unit::withTrashed()->where('slug', 'drop')->count(),
            'the trashed unit must be re-affirmed in place, never duplicated',
        );
        $this->assertSoftDeleted('units', ['slug' => 'drop']);

        // …though `is_active` IS rewritten underneath the tombstone: it is in
        // the upsert payload and `deleted_at` is not. Harmless (every read path
        // goes through the default soft-delete scope first) but pinned so the
        // "re-affirmed unchanged" reading of the line above cannot take hold.
        $this->assertTrue(
            Unit::withTrashed()->where('slug', 'drop')->firstOrFail()->is_active,
            'is_active is part of the upsert payload, so it is forced true even on a trashed row',
        );
    }

    /**
     * NEGATIVE CONTROL for the guard. Outside a tenant context the migration must
     * do nothing — `migrate:fresh` on the raw tenant connection (which is how the
     * whole test suite builds its database) would otherwise plant 13 rows into
     * every other suite's baseline.
     *
     * Without this case the four tests above would still pass with the guard
     * deleted, and the damage would surface as unrelated suites failing.
     */
    public function test_it_is_a_no_op_outside_a_tenant_context(): void
    {
        $this->assertFalse(tenancy()->initialized, 'precondition: no tenant is initialised');

        $this->runMigration();

        $this->assertSame(0, Unit::query()->count());
    }
}
