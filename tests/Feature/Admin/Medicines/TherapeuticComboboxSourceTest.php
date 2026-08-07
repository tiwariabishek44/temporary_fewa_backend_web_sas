<?php

namespace Tests\Feature\Admin\Medicines;

use App\Livewire\Admin\Shared\Combobox;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Therapeutic;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The `medicine_therapeutic` combobox source (config/combobox.php), added so
 * the two Therapeutics <select> fields on admin/medicines?tab=generics&
 * subTab=generics (the filter + the generic create/edit form) become
 * searchable instead of listing all ~400 therapeutic classes in a single
 * <select>. Mirrors ComboboxTest.php's coverage style, scoped to this source.
 */
class TherapeuticComboboxSourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_it_searches_the_configured_source(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Therapeutic::factory()->create(['name' => 'Loop Diuretics', 'is_active' => true]);
        Therapeutic::factory()->create(['name' => 'Antihistamines', 'is_active' => true]);

        Livewire::test(Combobox::class, ['source' => 'medicine_therapeutic'])
            ->set('search', 'Diuret')
            ->assertSee('Loop Diuretics')
            ->assertDontSee('Antihistamines');
    }

    public function test_inactive_rows_are_out_of_scope(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Therapeutic::factory()->create(['name' => 'Retired Class', 'is_active' => false]);

        Livewire::test(Combobox::class, ['source' => 'medicine_therapeutic'])
            ->set('search', 'Retired')
            ->assertDontSee('Retired Class')
            ->assertSee('No matches.');
    }

    public function test_selecting_sets_the_value_and_dispatches_the_event(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $therapeutic = Therapeutic::factory()->create(['name' => 'Beta Blockers', 'is_active' => true]);

        Livewire::test(Combobox::class, ['source' => 'medicine_therapeutic', 'name' => 'therapeutic_id'])
            ->set('search', 'Beta')
            ->call('select', $therapeutic->id)
            ->assertSet('value', $therapeutic->id)
            ->assertSet('selectedLabel', 'Beta Blockers')
            ->assertDispatched('combobox-selected', name: 'therapeutic_id', value: $therapeutic->id, label: 'Beta Blockers')
            ->assertSeeHtml('data-combobox-selected');
    }

    /**
     * Filter semantics: clearing the selection must be possible and land back
     * on "no value" — the parent (GenericTable::$therapeuticId) reads that as
     * "All therapeutics" (see GenericTherapeuticComboboxIntegrationTest).
     */
    public function test_clearing_resets_the_selection(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $therapeutic = Therapeutic::factory()->create(['is_active' => true]);

        Livewire::test(Combobox::class, ['source' => 'medicine_therapeutic', 'selected' => $therapeutic->id])
            ->assertSet('selectedLabel', $therapeutic->name)
            ->call('clear')
            ->assertSet('value', null)
            ->assertSet('selectedLabel', null);
    }

    /**
     * `therapeutics.systemic_id` is a required FK with no default — the
     * combobox's generic create flow only collects `label_column` + static
     * config attributes, with no way to prompt for a systemic. So, unlike
     * `medicine_company`/`medicine_generic`, this source is deliberately NOT
     * creatable (config/combobox.php: `'create' => null`) — wiring it up
     * would 500 on the very first "+ Create new" click. Both halves of the
     * guard are pinned: the button never renders, and the server-side action
     * refuses even if a client forged the request.
     */
    public function test_create_is_not_offered_for_this_source(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(Combobox::class, ['source' => 'medicine_therapeutic'])
            ->set('search', 'Anything')
            ->assertDontSeeHtml('data-combobox-create-toggle');

        // Not just a hidden button — the server-side action refuses too, even
        // if a client forged the request straight past the missing button.
        $combobox = new Combobox;
        $combobox->mount(source: 'medicine_therapeutic');
        $this->assertAborts(403, fn () => $combobox->create());
        $this->assertSame(0, Therapeutic::query()->count());
    }

    private function assertAborts(int $status, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected an abort with status {$status}.");
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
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
