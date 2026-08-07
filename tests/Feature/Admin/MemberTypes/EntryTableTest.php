<?php

namespace Tests\Feature\Admin\MemberTypes;

use App\Livewire\Admin\MemberTypes\EntryTable;
use App\Models\AdminUser;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Models\Permission;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class EntryTableTest extends TestCase
{
    use RefreshDatabase;

    private function curatedType(string $slug = 'leadership'): MemberType
    {
        return MemberType::create([
            'slug' => $slug,
            'name_en' => ucfirst($slug),
            'mode' => MemberType::MODE_CURATED,
            'field_schema' => [
                [
                    'slug' => 'name_en',
                    'label_en' => 'Name',
                    'label_ne' => '',
                    'type' => 'text',
                    'required' => true,
                    'public_visible' => true,
                    'order' => 0,
                    'options' => null,
                ],
            ],
        ]);
    }

    private function entry(MemberType $type, array $overrides = []): MemberTypeEntry
    {
        return MemberTypeEntry::create(array_merge([
            'member_type_id' => $type->id,
            'values' => ['name_en' => fake()->name()],
            'order_index' => 10,
            'publish_status' => 'draft',
            'is_active' => true,
        ], $overrides));
    }

    // ------------------------------------------------------------------
    // Scoping
    // ------------------------------------------------------------------

    public function test_lists_only_entries_for_this_member_type(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);

        $type = $this->curatedType('leadership');
        $other = $this->curatedType('advisors');

        $mine = $this->entry($type, ['values' => ['name_en' => 'Mine Entry']]);
        $theirs = $this->entry($other, ['values' => ['name_en' => 'Their Entry']]);

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->assertSee('Mine Entry')
            ->assertDontSee('Their Entry');
    }

    public function test_filters_by_publish_status(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);

        $type = $this->curatedType();
        $this->entry($type, ['values' => ['name_en' => 'A Draft'], 'publish_status' => 'draft']);
        $this->entry($type, ['values' => ['name_en' => 'A Published'], 'publish_status' => 'published']);

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->set('status', 'published')
            ->assertSee('A Published')
            ->assertDontSee('A Draft');
    }

    public function test_search_matches_primary_name_value(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);

        $type = $this->curatedType();
        $this->entry($type, ['values' => ['name_en' => 'Searchable Person']]);
        $this->entry($type, ['values' => ['name_en' => 'Hidden Person']]);

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->set('search', 'Searchable')
            ->assertSee('Searchable Person')
            ->assertDontSee('Hidden Person');
    }

    // ------------------------------------------------------------------
    // Reorder (scoped to this type)
    // ------------------------------------------------------------------

    public function test_move_down_swaps_order_within_the_type_only(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);

        $type = $this->curatedType('leadership');
        $other = $this->curatedType('advisors');

        $first = $this->entry($type, ['order_index' => 1]);
        $second = $this->entry($type, ['order_index' => 2]);
        // A foreign entry that sits between in raw order_index space but on
        // another type — must be ignored by the scoped reorder.
        $foreign = $this->entry($other, ['order_index' => 1]);

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->call('moveDown', $first->id);

        $this->assertSame(2, $first->fresh()->order_index);
        $this->assertSame(1, $second->fresh()->order_index);
        $this->assertSame(1, $foreign->fresh()->order_index); // untouched
    }

    public function test_move_up_on_first_row_is_a_noop(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);

        $type = $this->curatedType();
        $first = $this->entry($type, ['order_index' => 1]);
        $second = $this->entry($type, ['order_index' => 2]);

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->call('moveUp', $first->id);

        $this->assertSame(1, $first->fresh()->order_index);
        $this->assertSame(2, $second->fresh()->order_index);
    }

    // ------------------------------------------------------------------
    // Status + active toggles
    // ------------------------------------------------------------------

    public function test_toggle_active_flips_is_active(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);

        $type = $this->curatedType();
        $entry = $this->entry($type, ['is_active' => true]);

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->call('toggleActive', $entry->id);

        $this->assertFalse($entry->fresh()->is_active);
    }

    public function test_change_status_to_published_requires_publish_permission(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']); // no publish

        $type = $this->curatedType();
        $entry = $this->entry($type, ['publish_status' => 'draft']);

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->call('changeStatus', $entry->id, 'published');

        $this->assertSame('draft', $entry->fresh()->publish_status);
    }

    public function test_change_status_to_published_succeeds_with_publish_permission(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries', 'member_types.publish']);

        $type = $this->curatedType();
        $entry = $this->entry($type, ['publish_status' => 'draft']);

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->call('changeStatus', $entry->id, 'published');

        $this->assertSame('published', $entry->fresh()->publish_status);
        $this->assertNotNull($entry->fresh()->published_at);
    }

    // ------------------------------------------------------------------
    // Delete
    // ------------------------------------------------------------------

    public function test_delete_entry_removes_row_and_file(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();
        Storage::disk('public')->put('member-type-entries/'.$type->id.'/x.jpg', 'fake');
        $entry = $this->entry($type, ['photo_path' => 'member-type-entries/'.$type->id.'/x.jpg']);

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->call('deleteEntry', $entry->id);

        $this->assertDatabaseMissing('member_type_entries', ['id' => $entry->id]);
        Storage::disk('public')->assertMissing('member-type-entries/'.$type->id.'/x.jpg');
    }

    // ------------------------------------------------------------------
    // Authorization
    // ------------------------------------------------------------------

    public function test_user_without_manage_entries_is_forbidden(): void
    {
        $this->actingAsAdminWithPermissions([]);

        $type = $this->curatedType();

        Livewire::test(EntryTable::class, ['memberType' => $type])
            ->assertForbidden();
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
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'content',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
