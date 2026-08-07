<?php

namespace Tests\Feature\Admin\Medicines;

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
 * The "false in-use" delete bug in the medicines-module lookup tables.
 *
 * Companies, Generics, Systemics AND Units all SOFT-DELETE their own row (their
 * *Service::delete() call $model->delete() on a SoftDeletes model). Their delete
 * guard {@see \App\Livewire\Concerns\GuardsRestrictedDeletes} used to pre-count
 * referrers including SOFT-DELETED ones — via withTrashed() for the first three,
 * and (for Unit) by counting medicine_prices rows without checking whether the
 * owning medicine was itself trashed — all invisible in the admin UI. A lookup
 * whose only referrer was trashed therefore looked "in use by 1" and the delete
 * was wrongly BLOCKED, even though the DB would happily allow it (a soft delete
 * only sets deleted_at, so the restrict FK can never fire here).
 *
 * The fix counts only LIVE referrers, matching what an admin actually sees. This
 * test pins both halves for each of the four soft-delete lookups:
 *
 *   A/C/D/E  trashed-only referrer  → the lookup CAN be deleted (was RED pre-fix).
 *   *-control  a LIVE referrer      → the lookup is STILL blocked (negative
 *                                     control, green before and after — proves
 *                                     the legitimate guard survives).
 *
 * These drive the real Livewire delete() (service injected by the container), so
 * the whole guard path — pre-count + toast + actual soft delete — is exercised,
 * not just the closure in isolation.
 */
class DeleteGuardTrashedReferrerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // --- Company (referrer: Medicine.company_id) -------------------------------

    /** (A) The reported bug: only a TRASHED medicine points at the company. */
    public function test_company_with_only_a_trashed_medicine_can_be_deleted(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create(['name' => 'Trashed-Only Pharma']);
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

    /** (B) Negative control: a LIVE medicine must still block the delete. */
    public function test_company_with_a_live_medicine_is_still_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create(['name' => 'Live-Ref Pharma']);
        Medicine::factory()->create(['company_id' => $company->id]);

        Livewire::test(CompanyTable::class)
            ->call('delete', $company->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error'
                && str_contains($p['message'] ?? '', 'Live-Ref Pharma'));

        $this->assertDatabaseHas('companies', ['id' => $company->id, 'deleted_at' => null]);
    }

    // --- Generic (referrer: Medicine.generic_id) -------------------------------

    /** (C) trashed-only medicine via generic_id → deletable. */
    public function test_generic_with_only_a_trashed_medicine_can_be_deleted(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $generic = Generic::factory()->create(['name' => 'Trashed-Only Generic']);
        $medicine = Medicine::factory()->create(['generic_id' => $generic->id]);
        $medicine->delete();
        $this->assertSoftDeleted('medicines', ['id' => $medicine->id]);

        Livewire::test(GenericTable::class)
            ->call('delete', $generic->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'success')
            ->assertNotDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error');

        $this->assertSoftDeleted('generics', ['id' => $generic->id]);
    }

    /** (C-control) a LIVE medicine via generic_id must still block. */
    public function test_generic_with_a_live_medicine_is_still_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $generic = Generic::factory()->create(['name' => 'Live-Ref Generic']);
        Medicine::factory()->create(['generic_id' => $generic->id]);

        Livewire::test(GenericTable::class)
            ->call('delete', $generic->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error'
                && str_contains($p['message'] ?? '', 'Live-Ref Generic'));

        $this->assertDatabaseHas('generics', ['id' => $generic->id, 'deleted_at' => null]);
    }

    // --- Systemic (referrers: Therapeutic.systemic_id + Systemic.parent_id) ----

    /** (D) trashed-only Therapeutic via systemic_id → deletable. */
    public function test_systemic_with_only_a_trashed_therapeutic_can_be_deleted(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $systemic = Systemic::factory()->create(['name' => 'Trashed-Therapeutic Systemic']);
        $therapeutic = Therapeutic::factory()->create(['systemic_id' => $systemic->id]);
        $therapeutic->delete();
        $this->assertSoftDeleted('therapeutics', ['id' => $therapeutic->id]);

        Livewire::test(SystemicTable::class)
            ->call('delete', $systemic->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'success')
            ->assertNotDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error');

        $this->assertSoftDeleted('systemics', ['id' => $systemic->id]);
    }

    /** (D) trashed-only CHILD systemic via parent_id → deletable. */
    public function test_systemic_with_only_a_trashed_child_systemic_can_be_deleted(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $parent = Systemic::factory()->create(['name' => 'Trashed-Child Systemic']);
        $child = Systemic::factory()->create(['parent_id' => $parent->id]);
        $child->delete();
        $this->assertSoftDeleted('systemics', ['id' => $child->id]);

        Livewire::test(SystemicTable::class)
            ->call('delete', $parent->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'success')
            ->assertNotDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error');

        $this->assertSoftDeleted('systemics', ['id' => $parent->id]);
    }

    /** (D-control) a LIVE Therapeutic via systemic_id must still block. */
    public function test_systemic_with_a_live_therapeutic_is_still_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $systemic = Systemic::factory()->create(['name' => 'Live-Therapeutic Systemic']);
        Therapeutic::factory()->create(['systemic_id' => $systemic->id]);

        Livewire::test(SystemicTable::class)
            ->call('delete', $systemic->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error'
                && str_contains($p['message'] ?? '', 'Live-Therapeutic Systemic'));

        $this->assertDatabaseHas('systemics', ['id' => $systemic->id, 'deleted_at' => null]);
    }

    /** (D-control) a LIVE CHILD systemic via parent_id must still block. */
    public function test_systemic_with_a_live_child_systemic_is_still_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $parent = Systemic::factory()->create(['name' => 'Live-Child Systemic']);
        Systemic::factory()->create(['parent_id' => $parent->id]);

        Livewire::test(SystemicTable::class)
            ->call('delete', $parent->id)
            ->assertOk()
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error'
                && str_contains($p['message'] ?? '', 'Live-Child Systemic'));

        $this->assertDatabaseHas('systemics', ['id' => $parent->id, 'deleted_at' => null]);
    }

    // --- Unit (referrer: MedicinePrice.unit_id, owned by a Medicine) -----------

    /** (E) a Unit whose only price row belongs to a TRASHED medicine → deletable. */
    public function test_unit_with_only_a_trashed_medicines_price_can_be_deleted(): void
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

    /** (E-control) a Unit whose price row belongs to a LIVE medicine → still blocked. */
    public function test_unit_with_a_live_medicines_price_is_still_blocked(): void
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
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error'
                && str_contains($p['message'] ?? '', 'Strip'));

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'deleted_at' => null]);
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
