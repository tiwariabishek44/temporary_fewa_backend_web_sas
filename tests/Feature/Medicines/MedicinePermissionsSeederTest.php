<?php

namespace Tests\Feature\Medicines;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\MedicinePermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Medicine Catalog v2 (spec §8.3) adds `medicines.moderate` + `medicines.settings`.
 *
 * deploy.sh does NOT run ModuleSectorSeeder, so these keys only reach a tenant
 * through this seeder — a missing key means the Submissions/Claims/Settings tabs
 * are invisible to every admin, superadmin included.
 */
class MedicinePermissionsSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_it_seeds_all_three_medicine_permissions_and_grants_them_to_superadmin(): void
    {
        $superadmin = Role::query()->firstOrCreate(
            ['name' => 'superadmin'],
            ['display_name' => 'Superadmin'],
        );

        (new MedicinePermissionsSeeder)->run();

        $expected = ['medicines.manage', 'medicines.moderate', 'medicines.settings'];

        foreach ($expected as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'medicines']);
        }

        $granted = $superadmin->fresh()->permissions()->pluck('name')->all();

        foreach ($expected as $name) {
            $this->assertContains($name, $granted, "superadmin is missing [$name].");
        }
    }

    /**
     * WAVE 1B — the seeder must not re-introduce `medicines.import`.
     *
     * The CSV import feature is deleted and the permission is revoked from
     * existing tenants by a tenant data migration. The seeder is the OTHER half
     * of that fix: it runs at provision time, so if it still listed the
     * permission, every newly-provisioned tenant would be born with a permission
     * that grants nothing — and a re-run of the seeder on an existing tenant
     * would silently undo the migration.
     */
    public function test_it_does_not_seed_the_deleted_import_permission(): void
    {
        $superadmin = Role::query()->firstOrCreate(
            ['name' => 'superadmin'],
            ['display_name' => 'Superadmin'],
        );

        (new MedicinePermissionsSeeder)->run();

        $this->assertDatabaseMissing('permissions', ['name' => 'medicines.import']);

        $this->assertNotContains(
            'medicines.import',
            $superadmin->fresh()->permissions()->pluck('name')->all(),
            'The seeder re-granted a permission the tenant migration revokes.',
        );
    }

    public function test_it_is_idempotent(): void
    {
        Role::query()->firstOrCreate(['name' => 'superadmin'], ['display_name' => 'Superadmin']);

        (new MedicinePermissionsSeeder)->run();
        (new MedicinePermissionsSeeder)->run();

        $this->assertSame(
            3,
            Permission::query()->where('group', 'medicines')->count(),
            'Re-running the seeder duplicated permissions.',
        );
    }
}
