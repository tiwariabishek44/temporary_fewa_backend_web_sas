<?php

namespace Tests\Feature\Admin\MemberTypes;

use App\Livewire\Admin\MemberTypes\EntryForm;
use App\Models\AdminUser;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Models\Permission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class EntryFormTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A curated member type whose field_schema covers the common control types:
     * a required text field, an optional text field, and a richtext field.
     */
    private function curatedType(array $overrides = []): MemberType
    {
        return MemberType::create(array_merge([
            'slug' => 'leadership',
            'name_en' => 'Leadership',
            'mode' => MemberType::MODE_CURATED,
            'field_schema' => [
                [
                    'slug' => 'name_en',
                    'label_en' => 'Name (English)',
                    'label_ne' => '',
                    'type' => 'text',
                    'required' => true,
                    'public_visible' => true,
                    'order' => 0,
                    'options' => null,
                ],
                [
                    'slug' => 'role_title_en',
                    'label_en' => 'Role title',
                    'label_ne' => '',
                    'type' => 'text',
                    'required' => false,
                    'public_visible' => true,
                    'order' => 1,
                    'options' => null,
                ],
                [
                    'slug' => 'bio_en',
                    'label_en' => 'Biography',
                    'label_ne' => '',
                    'type' => 'richtext',
                    'required' => false,
                    'public_visible' => false,
                    'order' => 2,
                    'options' => null,
                ],
            ],
        ], $overrides));
    }

    // ------------------------------------------------------------------
    // Create
    // ------------------------------------------------------------------

    public function test_creating_an_entry_stores_typed_values_keyed_by_slug_and_photo(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();

        $component = Livewire::test(EntryForm::class, ['memberType' => $type])
            ->set('values.name_en', 'Asha Rai')
            ->set('values.role_title_en', 'President')
            ->set('values.bio_en', 'Leading the chapter since 2024.')
            ->set('publishStatus', 'draft')
            ->set('photo', UploadedFile::fake()->image('portrait.jpg', 600, 600))
            ->call('save')
            ->assertHasNoErrors();

        $entry = MemberTypeEntry::query()->first();

        $this->assertNotNull($entry);
        $this->assertSame($type->id, $entry->member_type_id);
        $this->assertSame('Asha Rai', $entry->values['name_en']);
        $this->assertSame('President', $entry->values['role_title_en']);
        $this->assertStringContainsString('Leading the chapter', $entry->values['bio_en']);

        // Only schema slugs land in values.
        $this->assertSame(['name_en', 'role_title_en', 'bio_en'], array_keys($entry->values));

        $this->assertNotNull($entry->photo_path);
        $this->assertStringStartsWith('member-type-entries/'.$type->id.'/', $entry->photo_path);
        Storage::disk('public')->assertExists($entry->photo_path);

        $component->assertSet('entry.id', $entry->id);
    }

    public function test_saving_redirects_to_membership_types_tab(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();

        Livewire::test(EntryForm::class, ['memberType' => $type])
            ->set('values.name_en', 'Asha Rai')
            ->set('publishStatus', 'draft')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.membership.index', [
                'tab' => 'types',
                'selectedMemberTypeId' => $type->id,
            ]));
    }

    public function test_required_schema_field_is_validated(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();

        Livewire::test(EntryForm::class, ['memberType' => $type])
            ->set('values.role_title_en', 'President')
            ->call('save')
            ->assertHasErrors(['values.name_en' => 'required']);

        $this->assertSame(0, MemberTypeEntry::query()->count());
    }

    public function test_order_index_is_scoped_to_the_member_type(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();
        $otherType = $this->curatedType(['slug' => 'advisors']);

        // An existing entry on a DIFFERENT type sits at a high order_index and
        // must NOT influence the new entry's scoped order.
        MemberTypeEntry::create([
            'member_type_id' => $otherType->id,
            'values' => ['name_en' => 'Other'],
            'order_index' => 9000,
            'publish_status' => 'draft',
        ]);

        // An existing entry on THIS type.
        MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['name_en' => 'First'],
            'order_index' => 10,
            'publish_status' => 'draft',
        ]);

        Livewire::test(EntryForm::class, ['memberType' => $type])
            ->set('values.name_en', 'Second')
            ->call('save')
            ->assertHasNoErrors();

        $new = MemberTypeEntry::query()
            ->where('member_type_id', $type->id)
            ->where('values->name_en', 'Second')
            ->first();

        $this->assertNotNull($new);
        // Scoped max (10) + step (10) = 20, NOT 9000 + step.
        $this->assertSame(20, $new->order_index);
    }

    public function test_select_field_value_must_be_one_of_the_options(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = MemberType::create([
            'slug' => 'grades',
            'name_en' => 'Grades',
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
                [
                    'slug' => 'grade',
                    'label_en' => 'Grade',
                    'label_ne' => '',
                    'type' => 'select',
                    'required' => true,
                    'public_visible' => true,
                    'order' => 1,
                    'options' => [
                        ['value' => 'a', 'label_en' => 'Grade A', 'label_ne' => ''],
                        ['value' => 'b', 'label_en' => 'Grade B', 'label_ne' => ''],
                    ],
                ],
            ],
        ]);

        Livewire::test(EntryForm::class, ['memberType' => $type])
            ->set('values.name_en', 'Someone')
            ->set('values.grade', 'z')
            ->call('save')
            ->assertHasErrors(['values.grade']);

        $this->assertSame(0, MemberTypeEntry::query()->count());
    }

    // ------------------------------------------------------------------
    // Edit
    // ------------------------------------------------------------------

    public function test_editing_updates_values_and_keeps_a_single_row(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();
        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['name_en' => 'Old Name', 'role_title_en' => 'Member'],
            'order_index' => 10,
            'publish_status' => 'draft',
        ]);

        Livewire::test(EntryForm::class, ['memberType' => $type, 'entry' => $entry])
            ->assertSet('values.name_en', 'Old Name')
            ->set('values.name_en', 'New Name')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, MemberTypeEntry::query()->count());
        $this->assertSame('New Name', $entry->fresh()->values['name_en']);
    }

    public function test_remove_photo_clears_photo_path_and_deletes_the_file(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();
        Storage::disk('public')->put('member-type-entries/'.$type->id.'/sample.jpg', 'fake');

        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['name_en' => 'Has Photo'],
            'photo_path' => 'member-type-entries/'.$type->id.'/sample.jpg',
            'order_index' => 10,
            'publish_status' => 'draft',
        ]);

        Livewire::test(EntryForm::class, ['memberType' => $type, 'entry' => $entry])
            ->call('removePhoto');

        $this->assertNull($entry->fresh()->photo_path);
        Storage::disk('public')->assertMissing('member-type-entries/'.$type->id.'/sample.jpg');
    }

    public function test_replacing_photo_deletes_the_previous_file(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();
        Storage::disk('public')->put('member-type-entries/'.$type->id.'/old.jpg', 'fake');

        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['name_en' => 'Swap Photo'],
            'photo_path' => 'member-type-entries/'.$type->id.'/old.jpg',
            'order_index' => 10,
            'publish_status' => 'draft',
        ]);

        Livewire::test(EntryForm::class, ['memberType' => $type, 'entry' => $entry])
            ->set('photo', UploadedFile::fake()->image('new.jpg', 500, 500))
            ->call('save')
            ->assertHasNoErrors();

        Storage::disk('public')->assertMissing('member-type-entries/'.$type->id.'/old.jpg');
        Storage::disk('public')->assertExists($entry->fresh()->photo_path);
    }

    // ------------------------------------------------------------------
    // Publish gating
    // ------------------------------------------------------------------

    public function test_publishing_requires_publish_permission(): void
    {
        // manage_entries but NOT publish.
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();

        Livewire::test(EntryForm::class, ['memberType' => $type])
            ->set('values.name_en', 'Draft Only')
            ->set('publishStatus', 'published')
            ->call('save')
            ->assertHasErrors('publishStatus');

        $this->assertSame(0, MemberTypeEntry::query()->where('publish_status', 'published')->count());
    }

    public function test_publishing_succeeds_with_publish_permission(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries', 'member_types.publish']);
        Storage::fake('public');

        $type = $this->curatedType();

        Livewire::test(EntryForm::class, ['memberType' => $type])
            ->set('values.name_en', 'Published Person')
            ->set('publishStatus', 'published')
            ->call('save')
            ->assertHasNoErrors();

        $entry = MemberTypeEntry::query()->first();

        $this->assertSame('published', $entry->publish_status);
        $this->assertNotNull($entry->published_at);
    }

    // ------------------------------------------------------------------
    // Authorization
    // ------------------------------------------------------------------

    public function test_user_without_manage_entries_is_forbidden(): void
    {
        $this->actingAsAdminWithPermissions([]); // no perms

        $type = $this->curatedType();

        Livewire::test(EntryForm::class, ['memberType' => $type])
            ->assertForbidden();
    }

    public function test_delete_removes_row_and_file(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();
        Storage::disk('public')->put('member-type-entries/'.$type->id.'/del.jpg', 'fake');

        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['name_en' => 'Delete Me'],
            'photo_path' => 'member-type-entries/'.$type->id.'/del.jpg',
            'order_index' => 10,
            'publish_status' => 'draft',
        ]);

        Livewire::test(EntryForm::class, ['memberType' => $type, 'entry' => $entry])
            ->call('delete');

        $this->assertDatabaseMissing('member_type_entries', ['id' => $entry->id]);
        Storage::disk('public')->assertMissing('member-type-entries/'.$type->id.'/del.jpg');
    }

    public function test_delete_redirects_to_membership_types_tab(): void
    {
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);
        Storage::fake('public');

        $type = $this->curatedType();

        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['name_en' => 'Delete Me'],
            'order_index' => 10,
            'publish_status' => 'draft',
        ]);

        Livewire::test(EntryForm::class, ['memberType' => $type, 'entry' => $entry])
            ->call('delete')
            ->assertRedirect(route('admin.membership.index', [
                'tab' => 'types',
                'selectedMemberTypeId' => $type->id,
            ]));

        $this->assertDatabaseMissing('member_type_entries', ['id' => $entry->id]);
    }

    public function test_delete_aborts_when_entry_belongs_to_a_different_type(): void
    {
        // An admin with manage_entries on type A must not be able to delete an
        // entry of type B. A crafted Livewire request can rebind the `entry`
        // model prop to a foreign entry id while `memberType` stays as type A;
        // we reproduce that mismatch by binding type A + a type-B entry, which
        // is precisely the state delete()'s ownership guard must reject.
        $this->actingAsAdminWithPermissions(['member_types.manage_entries']);

        $typeA = $this->curatedType();
        $typeB = $this->curatedType(['slug' => 'advisors']);

        $entryB = MemberTypeEntry::create([
            'member_type_id' => $typeB->id,
            'values' => ['name_en' => 'Belongs To B'],
            'order_index' => 10,
            'publish_status' => 'draft',
        ]);

        Livewire::test(EntryForm::class, ['memberType' => $typeA, 'entry' => $entryB])
            ->call('delete')
            ->assertForbidden();

        // The foreign entry must survive untouched.
        $this->assertDatabaseHas('member_type_entries', ['id' => $entryB->id]);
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
