<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Medicines\CompanyTable;
use App\Livewire\Admin\Medicines\GenericTable;
use App\Livewire\Admin\Medicines\SystemicTable;
use App\Livewire\Admin\Medicines\UnitTable;
use App\Models\AdminUser;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicinePrice;
use App\Models\Permission;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Models\Unit;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The false "in use" delete bug in the medicines-module lookup tables.
 *
 * The lookups are referenced through restrictOnDelete FKs (company_id, generic_id,
 * systemic_id, and — since 2026-07-14 — medicine_prices.unit_id), and the guard
 * originally pre-counted referrers WITH withTrashed() to avoid a raw 1451 → HTTP
 * 500 on a physical delete.
 *
 * Critical nuance — the restrict FK only fires on a PHYSICAL delete that removes
 * the parent row. EVERY current lookup consumer (Company, Generic, Systemic AND
 * Unit) SOFT-DELETES its own row (their *Service::delete() call $model->delete()
 * on a SoftDeletes model). A soft delete only sets deleted_at, so the parent row
 * is never removed and the restrict FK can NEVER fire on the admin delete path.
 * Counting trashed referrers therefore blocks a delete the DB would allow, against
 * a referrer the admin cannot even see. So the guard must count only LIVE
 * referrers, matching the UI:
 *
 *   - Company/Generic/Systemic count LIVE medicines/therapeutics/child systemics.
 *   - Unit counts price rows whose owning medicine is LIVE — MedicinePrice has no
 *     SoftDeletes, so a trashed medicine's price rows physically persist; the fix
 *     is to filter them out with whereHas('medicine') (Medicine's soft-delete
 *     global scope excludes trashed), NOT to count them.
 *
 * (Confirmed: app/ has no forceDelete/prune/hard-delete path for any of the four
 * lookups.) Layer 2 of the guard — the FK QueryException catch — stays as a safety
 * net for any hypothetical FUTURE hard-delete consumer.
 *
 * The pack-size and form cases retired with their tables.
 */
class MedicineLookupDeleteGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // --- The restrict FK that survived the dedup: medicine_prices.unit_id ---

    public function test_deleting_unit_referenced_by_a_price_row_does_not_500(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $unit = Unit::factory()->named('Strip')->create();
        $medicine = Medicine::factory()->create();
        MedicinePrice::factory()->tier('mrp')->create([
            'medicine_id' => $medicine->id,
            'unit_id' => $unit->id,
        ]);

        Livewire::test(UnitTable::class)
            ->call('delete', $unit->id)
            ->assertOk()
            ->assertDispatched('notify', function (string $event, array $params) {
                return ($params['type'] ?? null) === 'error'
                    && str_contains($params['message'] ?? '', 'Strip')
                    && str_contains($params['message'] ?? '', 'still in use');
            });

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'deleted_at' => null]);
    }

    /**
     * The Unit half of the same false "in use" bug. A unit whose only price row
     * belongs to a SOFT-DELETED medicine looks unused in the admin UI (the
     * medicine is invisible) and, because UnitService::delete() soft-deletes the
     * unit, the restrict FK never fires — so the delete must be ALLOWED. The
     * guard now filters price rows to live medicines via whereHas('medicine'), so
     * the trashed medicine's price no longer counts.
     */
    public function test_deleting_unit_referenced_only_by_a_trashed_medicines_price_is_allowed(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $unit = Unit::factory()->named('Vial')->create();
        $medicine = Medicine::factory()->create();
        MedicinePrice::factory()->tier('mrp')->create([
            'medicine_id' => $medicine->id,
            'unit_id' => $unit->id,
        ]);

        $medicine->delete();
        $this->assertSoftDeleted('medicines', ['id' => $medicine->id]);

        Livewire::test(UnitTable::class)
            ->call('delete', $unit->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'success')
            ->assertNotDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error');

        $this->assertSoftDeleted('units', ['id' => $unit->id]);
    }

    public function test_deleting_unreferenced_unit_succeeds(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $unit = Unit::factory()->named('Ampoule')->create();

        Livewire::test(UnitTable::class)
            ->call('delete', $unit->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'success');

        $this->assertSoftDeleted('units', ['id' => $unit->id]);
    }

    // --- Soft-delete lookups: only a LIVE referrer blocks; a trashed one does not ---

    /**
     * The reported bug: a company whose only medicine has been soft-deleted was
     * wrongly blocked with a false "in use by 1" toast. Company soft-deletes its
     * OWN row, so the restrict FK can never fire (the parent row is never removed),
     * and the trashed medicine is invisible in the admin list — the delete must
     * therefore be ALLOWED and the company itself soft-deleted.
     */
    public function test_deleting_company_referenced_only_by_trashed_medicine_is_allowed(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create(['name' => 'Acme Pharma']);
        $medicine = Medicine::factory()->create(['company_id' => $company->id]);
        $medicine->delete();
        $this->assertSoftDeleted('medicines', ['id' => $medicine->id]);

        Livewire::test(CompanyTable::class)
            ->call('delete', $company->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'success')
            ->assertNotDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error');

        $this->assertSoftDeleted('companies', ['id' => $company->id]);
    }

    public function test_deleting_generic_referenced_by_active_medicine_is_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $generic = Generic::factory()->create(['name' => 'Paracetamol']);
        Medicine::factory()->create(['generic_id' => $generic->id]);

        Livewire::test(GenericTable::class)
            ->call('delete', $generic->id)
            ->assertOk()
            ->assertDispatched('notify', function (string $event, array $params) {
                return ($params['type'] ?? null) === 'error'
                    && str_contains($params['message'] ?? '', 'Paracetamol');
            });

        $this->assertDatabaseHas('generics', ['id' => $generic->id, 'deleted_at' => null]);
    }

    public function test_deleting_unreferenced_generic_succeeds(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $generic = Generic::factory()->create(['name' => 'Ibuprofen']);

        Livewire::test(GenericTable::class)
            ->call('delete', $generic->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'success');

        $this->assertSoftDeleted('generics', ['id' => $generic->id]);
    }

    // --- Systemic: blocked by a referencing therapeutic (restrict FK) ---

    public function test_deleting_systemic_referenced_by_therapeutic_is_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $systemic = Systemic::factory()->create(['name' => 'Cardiovascular']);
        Therapeutic::factory()->create(['systemic_id' => $systemic->id]);

        Livewire::test(SystemicTable::class)
            ->call('delete', $systemic->id)
            ->assertOk()
            ->assertDispatched('notify', function (string $event, array $params) {
                return ($params['type'] ?? null) === 'error'
                    && str_contains($params['message'] ?? '', 'Cardiovascular');
            });

        $this->assertDatabaseHas('systemics', ['id' => $systemic->id, 'deleted_at' => null]);
    }

    public function test_deleting_unreferenced_systemic_succeeds(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $systemic = Systemic::factory()->create(['name' => 'Respiratory']);

        Livewire::test(SystemicTable::class)
            ->call('delete', $systemic->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'success');

        $this->assertSoftDeleted('systemics', ['id' => $systemic->id]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'medicines',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
