<?php

namespace Tests\Feature\Admin\Medicines;

use App\Livewire\Admin\Shared\Combobox;
use App\Models\AdminUser;
use App\Models\Company;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * <x-admin.combobox> / App\Livewire\Admin\Shared\Combobox (spec §8.2).
 *
 * The FROZEN contract Wave-1/2 tracks build against: search → pick → chip, plus
 * inline create; bound either with `wire-model` (#[Modelable]) or by listening
 * for `combobox-selected`.
 */
class ComboboxTest extends TestCase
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

        Company::factory()->create(['name' => 'Magnus Pharma', 'is_active' => true]);
        Company::factory()->create(['name' => 'Deurali Janta', 'is_active' => true]);

        Livewire::test(Combobox::class, ['source' => 'medicine_company'])
            ->set('search', 'Magn')
            ->assertSee('Magnus Pharma')
            ->assertDontSee('Deurali Janta');
    }

    public function test_inactive_rows_are_out_of_scope(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Company::factory()->create(['name' => 'Retired Pharma', 'is_active' => false]);

        Livewire::test(Combobox::class, ['source' => 'medicine_company'])
            ->set('search', 'Retired')
            ->assertDontSee('Retired Pharma')
            ->assertSee('No matches.');
    }

    public function test_selecting_sets_the_value_and_dispatches_the_event(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create(['name' => 'Magnus Pharma', 'is_active' => true]);

        Livewire::test(Combobox::class, ['source' => 'medicine_company', 'name' => 'form.company_id'])
            ->set('search', 'Magn')
            ->call('select', $company->id)
            ->assertSet('value', $company->id)
            ->assertSet('selectedLabel', 'Magnus Pharma')
            ->assertSet('search', '')
            ->assertDispatched('combobox-selected', name: 'form.company_id', value: $company->id, label: 'Magnus Pharma')
            ->assertSeeHtml('data-combobox-selected');
    }

    public function test_selecting_a_row_outside_the_source_scope_is_ignored(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $inactive = Company::factory()->create(['name' => 'Retired Pharma', 'is_active' => false]);

        Livewire::test(Combobox::class, ['source' => 'medicine_company'])
            ->call('select', $inactive->id)
            ->assertSet('value', null);
    }

    public function test_clearing_resets_the_selection(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create(['is_active' => true]);

        Livewire::test(Combobox::class, ['source' => 'medicine_company', 'selected' => $company->id])
            ->assertSet('selectedLabel', $company->name)
            ->call('clear')
            ->assertSet('value', null)
            ->assertSet('selectedLabel', null);
    }

    public function test_inline_create_makes_the_missing_row_and_selects_it(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(Combobox::class, ['source' => 'medicine_company'])
            ->set('search', 'Brand New Pharma')
            ->call('startCreate')
            ->assertSet('newLabel', 'Brand New Pharma')
            ->call('create')
            ->assertHasNoErrors()
            ->assertSet('selectedLabel', 'Brand New Pharma');

        $company = Company::query()->where('name', 'Brand New Pharma')->firstOrFail();

        // The configured service ran, so the slug was generated (not left null).
        $this->assertSame('brand-new-pharma', $company->slug);
        $this->assertTrue($company->is_active);
    }

    public function test_create_requires_a_label(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(Combobox::class, ['source' => 'medicine_company'])
            ->call('startCreate')
            ->set('newLabel', '')
            ->call('create')
            ->assertHasErrors('newLabel');
    }

    public function test_create_is_hidden_when_the_parent_switches_it_off(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(Combobox::class, ['source' => 'medicine_company', 'creatable' => false])
            ->set('search', 'Nothing')
            ->assertDontSeeHtml('data-combobox-create-toggle');
    }

    public function test_create_is_refused_when_the_parent_switched_it_off(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // Hiding the button is not the gate — the action re-checks.
        // (Livewire's test harness RENDERS an abort into a response instead of
        //  rethrowing, so the guard is exercised on the bare component — the
        //  same pattern MedicinesPageTest uses for its 403.)
        $combobox = new Combobox;
        $combobox->mount(source: 'medicine_company', creatable: false);

        $this->assertAborts(403, fn () => $combobox->create());
        $this->assertSame(0, Company::query()->count());
    }

    public function test_an_unregistered_source_is_rejected(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // `source` rides in client-tamperable Livewire state — an alias that is
        // not in config/combobox.php must never reach a model.
        $this->assertAborts(404, fn () => (new Combobox)->mount(source: 'App\\Models\\User'));
    }

    public function test_the_source_permission_is_enforced(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $this->assertAborts(403, fn () => (new Combobox)->mount(source: 'medicine_company'));
    }

    /**
     * WAVE-2 HARDENING. A non-admin (member-facing) source still carries a
     * permission, and it MUST be enforced. The old non-admin branch only checked
     * that the guard was authenticated — so the first member-facing source would
     * be permission-less, handing any logged-in member a search+create it was
     * never granted. `source`/`permission` ride in client-tamperable Livewire
     * state, so this is the same privilege-escalation class as the locked-prop
     * cases above.
     */
    public function test_a_non_admin_source_enforces_its_permission(): void
    {
        // A member-facing source: guarded on the `web` guard + a permission.
        config()->set('combobox.sources.member_company', [
            'model' => Company::class,
            'label_column' => 'name',
            'search_columns' => ['name'],
            'scope' => ['is_active' => true],
            'order_by' => 'name',
            'guard' => 'web',
            'permission' => 'medicines.contribute',
            'create' => null,
        ]);

        $user = User::factory()->create();
        session()->start();
        $this->actingAs($user, 'web');

        // WITHOUT the ability → denied. (Pre-fix, an authenticated web user sailed
        // straight through, because the branch ignored `permission` entirely.)
        $this->assertAborts(403, fn () => (new Combobox)->mount(source: 'member_company'));

        // WITH the ability → allowed: the component mounts.
        Gate::define('medicines.contribute', fn (User $actor): bool => true);

        $combobox = new Combobox;
        $combobox->mount(source: 'member_company');
        $this->assertSame('member_company', $combobox->source);
    }

    /**
     * `$value` is #[Modelable], so it must stay client-writable — which means a
     * browser can hand it an id the source's scope deliberately hides. select()
     * refuses those; the raw property update must behave the same way, so the id
     * the parent receives through wire:model always came out of the source the
     * parent asked for.
     */
    public function test_a_raw_property_update_cannot_smuggle_in_an_out_of_scope_value(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $inactive = Company::factory()->create(['name' => 'Hidden Co', 'is_active' => false]);

        Livewire::test(Combobox::class, ['source' => 'medicine_company'])
            ->set('value', $inactive->id)
            ->assertSet('value', null)
            ->assertSet('selectedLabel', null);
    }

    public function test_the_mount_only_props_are_locked_against_the_client(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // `source` decides which table is queried and `creatable` whether rows can
        // be made — neither may ever be re-written by the browser.
        foreach (['source' => 'medicine_generic', 'creatable' => true, 'disabled' => true] as $prop => $value) {
            try {
                Livewire::test(Combobox::class, ['source' => 'medicine_company', 'creatable' => false])
                    ->set($prop, $value);
                $this->fail("Property [$prop] is not locked — the client can overwrite it.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function assertAborts(int $status, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected an abort with status {$status}.");
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    /**
     * The frozen Blade signature, exercised through a real parent: this is what
     * proves `<x-admin.combobox … wire-model="…">` mounts (the wire:model mount
     * param is what Livewire wires to the child's #[Modelable] property).
     */
    public function test_the_blade_component_mounts_inside_a_parent_with_wire_model(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::component('combobox-test-parent', ComboboxTestParent::class);

        Livewire::test(ComboboxTestParent::class)
            ->assertSeeHtml('data-combobox="form.company_id"')
            ->assertSeeHtml('data-combobox-source="medicine_company"')
            ->assertSet('form.company_id', null);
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

/**
 * Stand-in for a Wave-1 form that binds a combobox with wire:model.
 */
class ComboboxTestParent extends Component
{
    /** @var array<string, mixed> */
    public array $form = ['company_id' => null];

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-admin.combobox source="medicine_company" wire-model="form.company_id" />
            </div>
        BLADE;
    }
}
