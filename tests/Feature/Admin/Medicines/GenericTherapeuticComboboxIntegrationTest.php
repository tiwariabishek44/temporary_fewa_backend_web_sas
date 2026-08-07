<?php

namespace Tests\Feature\Admin\Medicines;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Generic;
use App\Models\Permission;
use App\Models\TenantModule;
use App\Models\Therapeutic;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 15 — the Therapeutics <select> on admin/medicines?tab=generics&
 * subTab=generics listed all ~400 therapeutic classes with no search. Both
 * instances (the GenericTable filter and the GenericForm create/edit picker)
 * now go through <x-admin.combobox source="medicine_therapeutic">.
 *
 * These are real HTTP GETs (module + permission middleware included), not
 * Livewire::test() fragments (CLAUDE.md §11: Livewire::test() never proves a
 * layout/route actually serves the page) — modelled on
 * GenericsViewAllRedirectTest's fixture.
 */
class GenericTherapeuticComboboxIntegrationTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->initializeNcdaTenant();

        TenantModule::create([
            'tenant_id' => tenant()->id,
            'module_key' => 'medicines',
            'is_installed' => true,
        ]);
        AppSetting::query()->updateOrCreate(['key' => 'modules.medicines'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function listUrl(): string
    {
        return route('admin.medicines.index', ['tab' => 'generics', 'subTab' => 'generics']);
    }

    public function test_the_generic_list_filter_renders_the_therapeutic_combobox(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $response = $this->get($this->listUrl());

        $response->assertOk();
        $response->assertSee('data-combobox-source="medicine_therapeutic"', false);
        $response->assertSee('data-combobox="therapeuticId"', false);
    }

    /**
     * DEFAULT/CLEARED STATE — the combobox carries no value until a class is
     * picked, so "All therapeutics" (no filter) must still be the default: two
     * generics under two different classes both show up with no `?therapeutic=`
     * query string.
     */
    public function test_the_cleared_filter_shows_generics_from_every_class(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $classA = Therapeutic::factory()->create(['name' => 'Loop Diuretics']);
        $classB = Therapeutic::factory()->create(['name' => 'Antihistamines']);
        Generic::factory()->withTherapeutics($classA)->create(['name' => 'Furosemide']);
        Generic::factory()->withTherapeutics($classB)->create(['name' => 'Cetirizine']);

        $response = $this->get($this->listUrl());

        $response->assertOk();
        $response->assertSee('Furosemide');
        $response->assertSee('Cetirizine');
    }

    /**
     * The wire-model swap must not break the underlying `?therapeutic=` URL
     * binding (GenericTable::$therapeuticId, #[Url(as: 'therapeutic')]) or the
     * whereHas() filter it drives — the combobox is a new picker UI over the
     * SAME property.
     */
    public function test_filtering_by_a_therapeutic_id_still_narrows_the_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $wanted = Therapeutic::factory()->create(['name' => 'Loop Diuretics']);
        $other = Therapeutic::factory()->create(['name' => 'Antihistamines']);
        Generic::factory()->withTherapeutics($wanted)->create(['name' => 'Furosemide']);
        Generic::factory()->withTherapeutics($other)->create(['name' => 'Cetirizine']);

        $response = $this->get($this->listUrl().'&therapeutic='.$wanted->id);

        $response->assertOk();
        $response->assertSee('Furosemide');
        $response->assertDontSee('Cetirizine');
    }

    public function test_the_generic_create_form_renders_the_therapeutic_combobox(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $response = $this->get(route('admin.medicines.generics.create'));

        $response->assertOk();
        $response->assertSee('data-combobox-source="medicine_therapeutic"', false);
        $response->assertSee('data-combobox="therapeutic_id"', false);
    }

    /**
     * Editing a generic must preselect its primary therapeutic in the
     * combobox's chip — proving the wire-model bind correctly seeds the
     * nested component's initial `$value` from GenericForm::$therapeutic_id.
     */
    public function test_editing_a_generic_preselects_its_primary_therapeutic(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $therapeutic = Therapeutic::factory()->create(['name' => 'Loop Diuretics']);
        $generic = Generic::factory()->withTherapeutics($therapeutic)->create(['name' => 'Furosemide']);

        $response = $this->get(route('admin.medicines.generics.edit', $generic->id));

        $response->assertOk();
        $response->assertSee('data-combobox-source="medicine_therapeutic"', false);
        $response->assertSee('data-combobox-selected', false);
        $response->assertSee('Loop Diuretics');
    }

    /**
     * ISSUE #1 (review of commit 8f242226) — `config/combobox.php` scopes
     * `medicine_therapeutic` to `is_active => true`. Before the
     * displayLabelFor() fix, Combobox::mount() resolved the chip label
     * through that SAME scoped query even for a value seeded from the
     * parent, so a generic whose primary class was later toggled inactive
     * rendered a BLANK search box on the edit form — no chip, no visible
     * indication a class is still assigned, no way to see or clear it (the
     * underlying `therapeutic_id` FK is untouched; only the display broke).
     */
    public function test_editing_a_generic_whose_primary_therapeutic_is_now_inactive_still_shows_the_chip(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $therapeutic = Therapeutic::factory()->create(['name' => 'Retired Class', 'is_active' => false]);
        $generic = Generic::factory()->withTherapeutics($therapeutic)->create(['name' => 'Furosemide']);

        $response = $this->get(route('admin.medicines.generics.edit', $generic->id));

        $response->assertOk();
        // The chip marker must be present — a blank box (pre-fix) renders
        // `data-combobox-search` instead and never emits this attribute.
        $response->assertSee('data-combobox-selected', false);
        $response->assertSee('Retired Class');
    }

    /**
     * ISSUE #1, filter half — a bookmarked/legacy `?therapeutic=<inactive-id>`
     * URL still narrows the list (whereHas() is not is_active-scoped), but
     * pre-fix the filter chip rendered blank with no indication a filter is
     * even active.
     */
    public function test_filtering_by_an_inactive_therapeutic_id_still_shows_the_chip(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $therapeutic = Therapeutic::factory()->create(['name' => 'Retired Class', 'is_active' => false]);
        Generic::factory()->withTherapeutics($therapeutic)->create(['name' => 'Furosemide']);

        $response = $this->get($this->listUrl().'&therapeutic='.$therapeutic->id);

        $response->assertOk();
        $response->assertSee('data-combobox-selected', false);
        $response->assertSee('Retired Class');
    }

    /**
     * ISSUE #2 — a server-side proxy for "picking an option actually updates
     * the parent filter". The real sync is Livewire's nested-modelable
     * mechanism (Alpine `x-modelable` + `wire:model="$parent.<prop>"`),
     * which `Livewire::test()`/PHPUnit cannot execute (it is client-side JS).
     * This asserts the SERVER actually emitted the correct wiring onto the
     * combobox's root element — i.e. the binding is configured correctly —
     * NOT that a click completes the round trip. That last mile is Alpine-
     * driven and can only be confirmed in a real browser (see report).
     */
    public function test_the_filter_combobox_is_nested_modelable_bound_to_therapeutic_id(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $response = $this->get($this->listUrl());

        $response->assertOk();
        $response->assertSee('wire:model="$parent.therapeuticId"', false);
        $response->assertSee('x-modelable="$wire.value"', false);
    }

    /** ISSUE #2, form half — same nested-modelable proxy, for `therapeutic_id`. */
    public function test_the_form_combobox_is_nested_modelable_bound_to_therapeutic_id(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $response = $this->get(route('admin.medicines.generics.create'));

        $response->assertOk();
        $response->assertSee('wire:model="$parent.therapeutic_id"', false);
        $response->assertSee('x-modelable="$wire.value"', false);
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
