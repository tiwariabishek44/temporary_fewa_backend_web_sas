<?php

namespace Tests\Feature\Admin\NcdaBusinessDirectory;

use App\Livewire\Admin\NcdaBusinessDirectory\FieldsConfig;
use App\Models\AdminUser;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Covers the admin Directory Fields reorder controls: the numeric
 * sort_order input is replaced by up/down arrows + drag-and-drop, backed by
 * moveUp / moveDown / reorder on the Livewire component.
 */
class FieldsConfigTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function makeField(string $key, int $sort): NcdaBusinessListingFieldDefinition
    {
        return NcdaBusinessListingFieldDefinition::create([
            'key' => $key,
            'label_en' => ucfirst($key),
            'label_ne' => $key,
            'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => false,
            'is_public' => true,
            'sort_order' => $sort,
        ]);
    }

    public function test_move_down_swaps_sort_order_with_next_field(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.fields.manage']);

        $a = $this->makeField('alpha', 10);
        $b = $this->makeField('bravo', 20);

        Livewire::test(FieldsConfig::class)->call('moveDown', $a->id);

        // alpha now sorts after bravo.
        $this->assertGreaterThan($b->fresh()->sort_order, $a->fresh()->sort_order);
    }

    public function test_move_up_swaps_sort_order_with_previous_field(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.fields.manage']);

        $a = $this->makeField('alpha', 10);
        $b = $this->makeField('bravo', 20);

        Livewire::test(FieldsConfig::class)->call('moveUp', $b->id);

        $this->assertLessThan($a->fresh()->sort_order, $b->fresh()->sort_order);
    }

    public function test_move_is_a_noop_at_the_list_boundary(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.fields.manage']);

        $a = $this->makeField('alpha', 10);
        $b = $this->makeField('bravo', 20);

        // Top field cannot move further up; bottom cannot move further down.
        Livewire::test(FieldsConfig::class)->call('moveUp', $a->id);
        Livewire::test(FieldsConfig::class)->call('moveDown', $b->id);

        $this->assertLessThan($b->fresh()->sort_order, $a->fresh()->sort_order);
    }

    public function test_reorder_respreads_sort_order_to_match_supplied_id_order(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.fields.manage']);

        $a = $this->makeField('alpha', 10);
        $b = $this->makeField('bravo', 20);
        $c = $this->makeField('charlie', 30);

        // Drag charlie to the front: new order [c, a, b].
        Livewire::test(FieldsConfig::class)->call('reorder', [$c->id, $a->id, $b->id]);

        $ordered = NcdaBusinessListingFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('key')
            ->all();

        $this->assertSame(['charlie', 'alpha', 'bravo'], $ordered);
        $this->assertSame(0, $c->fresh()->sort_order);
        $this->assertSame(10, $a->fresh()->sort_order);
        $this->assertSame(20, $b->fresh()->sort_order);
    }

    public function test_reorder_ignores_unknown_ids(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.fields.manage']);

        $a = $this->makeField('alpha', 10);
        $b = $this->makeField('bravo', 20);

        // 999999 is not a real field — it must be skipped, not crash.
        Livewire::test(FieldsConfig::class)->call('reorder', [$b->id, 999999, $a->id]);

        $ordered = NcdaBusinessListingFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('key')
            ->all();

        $this->assertSame(['bravo', 'alpha'], $ordered);
    }

    public function test_reorder_requires_fields_manage_permission(): void
    {
        // mount() gates on fields.manage, so an admin lacking it cannot reach
        // the reorder action. A bare admin (no permissions) is denied — assert
        // the guard via a direct mount() call (matches CategoriesIndexTest).
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new FieldsConfig;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for an admin without fields.manage.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_starting_a_new_field_defaults_sort_order_to_end_of_list(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.fields.manage']);

        $this->makeField('alpha', 10);
        $this->makeField('bravo', 40);

        Livewire::test(FieldsConfig::class)
            ->call('startNew')
            ->assertSet('form.sort_order', 50);
    }

    public function test_save_requires_fields_manage_permission(): void
    {
        // Simulate a mid-session permission revocation: the component was
        // mounted by an authorized admin, but the acting admin now lacks
        // fields.manage. save() must abort(403) and write nothing — Livewire
        // state persists server-side, so mount()'s gate is not re-run here.
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new FieldsConfig;
        $component->form = [
            'key' => 'sneaky_field',
            'label_en' => 'Sneaky',
            'label_ne' => 'Sneaky',
            'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => false,
            'is_public' => true,
            'options_json' => [],
            'sort_order' => 0,
        ];

        try {
            $component->save();
            $this->fail('Expected save() to abort with 403 for an admin without fields.manage.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('ncda_business_listing_field_definitions', ['key' => 'sneaky_field']);
    }

    public function test_delete_requires_fields_manage_permission(): void
    {
        $field = $this->makeField('keep_me', 10);

        // Acting admin lacks fields.manage → delete() must abort and leave the
        // row intact.
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new FieldsConfig;

        try {
            $component->delete($field->id);
            $this->fail('Expected delete() to abort with 403 for an admin without fields.manage.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseHas('ncda_business_listing_field_definitions', ['id' => $field->id]);
    }

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'ncda_business_directory',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
