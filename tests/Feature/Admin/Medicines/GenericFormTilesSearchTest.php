<?php

namespace Tests\Feature\Admin\Medicines;

use App\Livewire\Admin\Medicines\GenericForm;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Generic;
use App\Models\Indication;
use App\Models\Permission;
use App\Models\TenantModule;
use App\Models\Therapeutic;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Two additions to the New/Edit Generic admin form (GenericForm):
 *
 *   1. A server-side SEARCH BAR over the ~1,654 active indications, where an
 *      already-selected indication stays visible even when it does not match.
 *   2. A browseable, single-select TILE LIST for the primary therapeutic class,
 *      restored ALONGSIDE the search combobox (commit 8f242226 had replaced the
 *      old <select> with a search-only combobox).
 *
 * Livewire::test() drives the component directly for the search/select logic;
 * the create-page smoke is a real HTTP GET (module + permission middleware),
 * per CLAUDE.md §11 (Livewire::test() never proves a route actually serves).
 */
class GenericFormTilesSearchTest extends TestCase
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

    // ── Change 1: indications search ─────────────────────────────────────────

    public function test_indication_search_filters_the_list_by_name(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Indication::factory()->create(['name' => 'Fever']);
        Indication::factory()->create(['name' => 'Headache']);

        Livewire::test(GenericForm::class)
            ->set('indicationSearch', 'Fever')
            ->assertSee('Fever')
            ->assertDontSee('Headache');
    }

    public function test_a_selected_indication_stays_visible_when_it_does_not_match_the_search(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $selected = Indication::factory()->create(['name' => 'Hypertension']);
        Indication::factory()->create(['name' => 'Fever']);
        Indication::factory()->create(['name' => 'Cough']);

        Livewire::test(GenericForm::class)
            // Select an indication that will NOT match the later search term.
            ->call('toggleIndication', $selected->id)
            ->set('indicationSearch', 'Fever')
            ->assertSee('Fever')          // matches the term
            ->assertSee('Hypertension')   // selected → stays visible despite no match
            ->assertDontSee('Cough');     // neither matching nor selected → hidden
    }

    public function test_empty_search_shows_every_active_indication(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Indication::factory()->create(['name' => 'Fever']);
        Indication::factory()->create(['name' => 'Headache']);

        Livewire::test(GenericForm::class)
            ->set('indicationSearch', '')
            ->assertSee('Fever')
            ->assertSee('Headache');
    }

    // ── Change 2: therapeutic browse tiles ───────────────────────────────────

    public function test_select_therapeutic_sets_the_primary_and_toggling_it_clears(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $therapeutic = Therapeutic::factory()->create(['name' => 'Beta Blockers']);

        Livewire::test(GenericForm::class)
            ->call('selectTherapeutic', $therapeutic->id)
            ->assertSet('therapeutic_id', $therapeutic->id)
            // The highlight is derived from $therapeutic_id, so the selected tile
            // renders aria-pressed="true".
            ->assertSeeHtml('aria-pressed="true"')
            // Clicking the same tile again toggles the selection off.
            ->call('selectTherapeutic', $therapeutic->id)
            ->assertSet('therapeutic_id', null);
    }

    public function test_select_therapeutic_ignores_an_inactive_id(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $inactive = Therapeutic::factory()->create(['name' => 'Retired Class', 'is_active' => false]);

        Livewire::test(GenericForm::class)
            ->call('selectTherapeutic', $inactive->id)
            ->assertSet('therapeutic_id', null);
    }

    public function test_select_therapeutic_ignores_a_nonexistent_id(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(GenericForm::class)
            ->call('selectTherapeutic', 987654)
            ->assertSet('therapeutic_id', null);
    }

    /**
     * The combobox chip stays in sync with the tile selection via the :key on
     * the combobox (combobox-therapeutic-<id>): when $therapeutic_id changes the
     * key changes, Livewire re-mounts the combobox, and mount() rebuilds the
     * chip from the new value. This asserts the SERVER derives that key from
     * $therapeutic_id — two independent full mounts, "none" vs a selected id.
     *
     * (The post-click re-mount itself is Alpine/JS driven and cannot be observed
     * through Livewire::test() after a ->call() update — same last-mile caveat
     * GenericTherapeuticComboboxIntegrationTest documents; it is browser-verified.)
     */
    public function test_the_combobox_key_is_derived_from_the_selected_therapeutic(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // Fresh create form — no selection → the "none" key.
        Livewire::test(GenericForm::class)
            ->assertSeeHtml('combobox-therapeutic-none');

        // Edit a generic whose primary class is preselected at mount → the key
        // carries that id, so a tile pick that mutates $therapeutic_id will
        // change the key and re-mount the combobox.
        $therapeutic = Therapeutic::factory()->create(['name' => 'Loop Diuretics']);
        $generic = Generic::factory()->withTherapeutics($therapeutic)->create(['name' => 'Furosemide']);

        Livewire::test(GenericForm::class, ['id' => $generic->id])
            ->assertSet('therapeutic_id', $therapeutic->id)
            ->assertSeeHtml('combobox-therapeutic-'.$therapeutic->id);
    }

    /**
     * Check C2 regression: a pick made through the COMBOBOX (not a tile) must
     * repaint the browse tiles. The combobox's modelable binding updates
     * therapeutic_id client-side but never re-renders this parent, so the tile
     * highlight went stale; GenericForm now listens for the combobox's
     * `combobox-selected` event, forcing the parent round-trip that repaints.
     */
    public function test_a_combobox_pick_event_repaints_the_browse_tiles(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $ace = Therapeutic::factory()->create(['name' => 'ACE Inhibitors']);
        Therapeutic::factory()->create(['name' => 'Statins']);

        $component = Livewire::test(GenericForm::class)
            ->dispatch('combobox-selected', name: 'therapeutic_id', value: $ace->id)
            ->assertSet('therapeutic_id', $ace->id)
            ->assertSeeHtml('aria-pressed="true"');

        // Exactly one tile carries the selected marker (only aria-pressed users
        // on this page are the browse tiles), so the highlight moved to the
        // picked class and did not leave a second tile stale.
        $this->assertSame(1, substr_count($component->html(), 'aria-pressed="true"'));
    }

    /** Clearing through the combobox event drops the highlight from every tile. */
    public function test_a_combobox_clear_event_unhighlights_all_tiles(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $ther = Therapeutic::factory()->create(['name' => 'Loop Diuretics']);

        Livewire::test(GenericForm::class)
            ->dispatch('combobox-selected', name: 'therapeutic_id', value: $ther->id)
            ->assertSet('therapeutic_id', $ther->id)
            ->assertSeeHtml('aria-pressed="true"')
            ->dispatch('combobox-selected', name: 'therapeutic_id', value: null)
            ->assertSet('therapeutic_id', null)
            ->assertDontSeeHtml('aria-pressed="true"');
    }

    /** The listener only reacts to THIS form's source, never another combobox's. */
    public function test_a_combobox_event_from_another_source_is_ignored(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $ther = Therapeutic::factory()->create(['name' => 'Beta Blockers']);

        Livewire::test(GenericForm::class)
            ->dispatch('combobox-selected', name: 'therapeutic_id', value: $ther->id)
            ->assertSet('therapeutic_id', $ther->id)
            ->dispatch('combobox-selected', name: 'medicine_company', value: 999)
            ->assertSet('therapeutic_id', $ther->id);
    }

    // ── HTTP smoke: create page renders all three surfaces ───────────────────

    public function test_the_create_page_renders_search_combobox_and_browse_tiles(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Therapeutic::factory()->create(['name' => 'Loop Diuretics']);
        Indication::factory()->create(['name' => 'Fever']);

        $response = $this->get(route('admin.medicines.generics.create'));

        $response->assertOk();
        // Indications search input.
        $response->assertSee('wire:model.live.debounce.300ms="indicationSearch"', false);
        // The therapeutic search combobox (unchanged intent).
        $response->assertSee('data-combobox-source="medicine_therapeutic"', false);
        // The restored browse tile list.
        $response->assertSee('wire:click="selectTherapeutic(', false);
        $response->assertSee('Loop Diuretics');
        // Both list surfaces are populated.
        $response->assertSee('Fever');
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
