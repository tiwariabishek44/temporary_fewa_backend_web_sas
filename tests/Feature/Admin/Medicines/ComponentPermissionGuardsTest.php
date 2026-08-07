<?php

namespace Tests\Feature\Admin\Medicines;

use App\Livewire\Admin\Medicines\CompanyForm;
use App\Livewire\Admin\Medicines\CompanyTable;
use App\Livewire\Admin\Medicines\GenericForm;
use App\Livewire\Admin\Medicines\GenericTable;
use App\Livewire\Admin\Medicines\IndicationForm;
use App\Livewire\Admin\Medicines\IndicationTable;
use App\Livewire\Admin\Medicines\MedicineForm;
use App\Livewire\Admin\Medicines\MedicineTable;
use App\Livewire\Admin\Medicines\QuickAddMedicine;
use App\Livewire\Admin\Medicines\SystemicForm;
use App\Livewire\Admin\Medicines\SystemicTable;
use App\Livewire\Admin\Medicines\TherapeuticForm;
use App\Livewire\Admin\Medicines\TherapeuticTable;
use App\Livewire\Admin\Medicines\UnitForm;
use App\Livewire\Admin\Medicines\UnitTable;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Component;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * DEFENSE IN DEPTH — layer 3 of 3.
 *
 * The Medicines admin surface is guarded three times over, and each layer must
 * hold on its own:
 *
 *   1. ROUTE      `admin.permission:medicines.manage|import|moderate|settings`
 *                 on /admin/medicines/{tab?} — but it deliberately admits ANY
 *                 medicines.* permission, so a settings-only admin can reach
 *                 their own tab. It therefore cannot protect the manage-only
 *                 children by itself.
 *   2. SHELL      MedicinesPage::normaliseState() clamps the client-writable
 *                 $tab/$subTab back to what the admin may see, so the shell
 *                 never renders a child the caller may not have. Covered by
 *                 MedicinesPageTest's tamper cases.
 *   3. COMPONENT  ← THIS FILE. Each child refuses independently in its own
 *                 mount(). Layers 1 and 2 close every path that exists TODAY;
 *                 the moment one of these components is rendered from a NEW
 *                 surface (another page, a modal, a future dashboard widget)
 *                 neither of them runs, and the hole reopens silently with a
 *                 green suite. This layer is what makes that impossible.
 *
 * TWO TRAPS THIS EFFORT WAS ALREADY BITTEN BY — the reason every case below
 * drives the BARE component rather than Livewire::test():
 *
 *   a. abort() does NOT throw inside Livewire::test(). Its RequestBroker renders
 *      the HttpException into a response instead of rethrowing, so an
 *      authorization test written through the Livewire harness passes even when
 *      the guard is entirely ABSENT. `(new X)->mount()` is the only shape that
 *      actually observes the abort.
 *   b. A test that goes through MedicinesPage proves nothing about the component:
 *      the shell's clamp (layer 2) would deny first, leaving a green test over an
 *      unguarded component. Every case here mounts the child directly, with no
 *      shell in the picture.
 *
 * Each denial case below was confirmed RED against the unguarded components
 * before the guards landed.
 */
class ComponentPermissionGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    /**
     * The escalation shape: the admin DOES hold a medicines.* permission — enough
     * to get through the route gate at /admin/medicines — just not THIS one.
     *
     * @dataProvider guardedComponentProvider
     *
     * @param  class-string<Component>  $component
     */
    public function test_the_component_refuses_an_admin_holding_a_different_medicines_permission(
        string $component,
        string $required,
        string $held,
    ): void {
        $this->actingAsAdminWithPermissions([$held]);

        $this->assertMountAborts403(
            $component,
            'ESCALATION: '.class_basename($component).' mounted for an admin holding only ['.$held.'] — it requires ['.$required.'].',
        );
    }

    /**
     * @dataProvider guardedComponentProvider
     *
     * @param  class-string<Component>  $component
     */
    public function test_the_component_refuses_an_admin_with_no_permissions_at_all(
        string $component,
        string $required,
    ): void {
        $this->actingAsAdminWithPermissions([]);

        $this->assertMountAborts403(
            $component,
            'ESCALATION: '.class_basename($component).' mounted for an admin with NO permissions — it requires ['.$required.'].',
        );
    }

    /**
     * PermissionHelper::adminCan(null) denies, so an unauthenticated caller is
     * refused too — the component never assumes an admin is even logged in.
     *
     * @dataProvider guardedComponentProvider
     *
     * @param  class-string<Component>  $component
     */
    public function test_the_component_refuses_an_unauthenticated_caller(string $component): void
    {
        $this->assertGuest('admin');

        $this->assertMountAborts403(
            $component,
            'ESCALATION: '.class_basename($component).' mounted for a caller who is not authenticated at all.',
        );
    }

    /**
     * POSITIVE CONTROL. Without this, every assertion above could be passing for
     * the wrong reason (e.g. mount() aborting unconditionally, or the harness
     * throwing before it ever reaches the guard). The permitted admin must get
     * through.
     *
     * @dataProvider guardedComponentProvider
     *
     * @param  class-string<Component>  $component
     */
    public function test_the_component_mounts_for_an_admin_who_holds_its_permission(
        string $component,
        string $required,
    ): void {
        $this->actingAsAdminWithPermissions([$required]);

        (new $component)->mount();

        $this->assertTrue(true, class_basename($component).' mounted for a ['.$required.'] admin.');
    }

    /**
     * An admin whose account has been deactivated holds their permission rows but
     * must not be able to exercise them (PermissionHelper checks is_active).
     *
     * @dataProvider guardedComponentProvider
     *
     * @param  class-string<Component>  $component
     */
    public function test_the_component_refuses_a_deactivated_admin_who_holds_the_permission(
        string $component,
        string $required,
    ): void {
        $admin = $this->actingAsAdminWithPermissions([$required]);
        $admin->forceFill(['is_active' => false])->save();

        $this->assertMountAborts403(
            $component,
            'ESCALATION: '.class_basename($component).' mounted for a DEACTIVATED admin holding ['.$required.'].',
        );
    }

    /**
     * component => [required permission, a different medicines.* permission the
     * admin holds instead]. `medicines.manage` is the manage-only set.
     *
     * The negative control MUST be a permission that still EXISTS. CompanyTable
     * and IndicationTable used `medicines.import`, which Wave 1B deletes: an
     * admin can no longer hold it, so those rows would have kept passing while
     * proving nothing (a guard trivially denies a permission nobody has). They
     * now use `medicines.settings` — a real, grantable permission that genuinely
     * must not open a manage-gated table. See spec §4.3(a).
     *
     * QuickAddMedicine is the sharpest case in the table: it is the only WRITE
     * (it creates medicines, and companies inline), and the shell renders it into
     * the HEADER rather than into a panel — which is why the panel-shaped tamper
     * tests structurally could not see it.
     *
     * @return array<string, array{0: class-string<Component>, 1: string, 2: string}>
     */
    public static function guardedComponentProvider(): array
    {
        return [
            'GenericTable' => [GenericTable::class, 'medicines.manage', 'medicines.settings'],
            'MedicineTable' => [MedicineTable::class, 'medicines.manage', 'medicines.settings'],
            'CompanyTable' => [CompanyTable::class, 'medicines.manage', 'medicines.settings'],
            'SystemicTable' => [SystemicTable::class, 'medicines.manage', 'medicines.moderate'],
            'TherapeuticTable' => [TherapeuticTable::class, 'medicines.manage', 'medicines.moderate'],
            'IndicationTable' => [IndicationTable::class, 'medicines.manage', 'medicines.settings'],
            // UnitTable had no guard until the Brands → Units & Tiers slot started
            // rendering it (its Track-C panel never shipped, so nothing mounted it
            // and the gap was latent). It is a DELETE surface, so it belongs here.
            'UnitTable' => [UnitTable::class, 'medicines.manage', 'medicines.settings'],
            'QuickAddMedicine' => [QuickAddMedicine::class, 'medicines.manage', 'medicines.settings'],
            // The create/edit Form components — same manage-only gate as their
            // sibling Tables. mount(?int $id = null) runs the guard before any
            // record load, so (new Form)->mount() (no id) exercises it directly.
            'MedicineForm' => [MedicineForm::class, 'medicines.manage', 'medicines.settings'],
            'GenericForm' => [GenericForm::class, 'medicines.manage', 'medicines.settings'],
            'CompanyForm' => [CompanyForm::class, 'medicines.manage', 'medicines.import'],
            'SystemicForm' => [SystemicForm::class, 'medicines.manage', 'medicines.moderate'],
            'TherapeuticForm' => [TherapeuticForm::class, 'medicines.manage', 'medicines.moderate'],
            'IndicationForm' => [IndicationForm::class, 'medicines.manage', 'medicines.import'],
            'UnitForm' => [UnitForm::class, 'medicines.manage', 'medicines.settings'],
        ];
    }

    /**
     * `$this->fail()` throws an AssertionFailedError, NOT an HttpException, so a
     * component that fails to abort cannot be swallowed by the catch below.
     *
     * @param  class-string<Component>  $component
     */
    private function assertMountAborts403(string $component, string $message): void
    {
        try {
            (new $component)->mount();

            $this->fail($message);
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode(), $message);
        }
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
