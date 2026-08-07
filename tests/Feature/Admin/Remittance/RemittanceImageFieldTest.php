<?php

namespace Tests\Feature\Admin\Remittance;

use App\Livewire\Admin\Remittance\RemittanceEntryForm;
use App\Livewire\Admin\Remittance\RemittanceFieldsPage;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemittanceImageFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Storage::fake('public');
    }

    public function test_uploading_an_image_stores_the_path_in_custom_fields(): void
    {
        $this->makeAdmin(['remittance.manage']);
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'logo', 'scope' => 'entry', 'label_en' => 'Logo', 'type' => 'image', 'sort_order' => 20]);

        Livewire::test(RemittanceEntryForm::class)
            ->set('custom_fields.name_en', 'IME Remit')
            ->set('pendingImages.logo', UploadedFile::fake()->image('ime.png'))
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.remittance.entries'));

        $entry = RemittanceEntry::first();
        $this->assertNotNull($entry);
        $path = $entry->custom_fields['logo'] ?? null;
        $this->assertIsString($path);
        $this->assertStringContainsString("remittance-providers/{$entry->id}/logo.", $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_required_image_with_no_upload_and_no_existing_path_fails_validation(): void
    {
        $this->makeAdmin(['remittance.manage']);
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'logo', 'scope' => 'entry', 'label_en' => 'Logo', 'type' => 'image', 'required' => true, 'sort_order' => 20]);

        // Create: required image, no upload, no existing stored path → must error.
        Livewire::test(RemittanceEntryForm::class)
            ->set('custom_fields.name_en', 'IME Remit')
            ->call('save')
            ->assertHasErrors(['pendingImages.logo' => 'required']);

        $this->assertNull(RemittanceEntry::first());
    }

    public function test_required_image_with_existing_path_and_no_new_upload_passes(): void
    {
        $this->makeAdmin(['remittance.manage']);
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'logo', 'scope' => 'entry', 'label_en' => 'Logo', 'type' => 'image', 'required' => true, 'sort_order' => 20]);

        // Pre-store an image path on the entry (the required image was set before).
        $existingPath = 'remittance-providers/77/logo.png';
        Storage::disk('public')->put($existingPath, 'fake-bytes');
        $entry = RemittanceEntry::create([
            'custom_fields' => ['name_en' => 'IME Remit', 'logo' => $existingPath],
            'is_active' => true,
        ]);

        // Edit the name only, no new upload — the existing path satisfies "required".
        Livewire::test(RemittanceEntryForm::class, ['entryId' => $entry->id])
            ->set('custom_fields.name_en', 'IME Remit (renamed)')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.remittance.entries'));

        $fresh = $entry->fresh();
        $this->assertSame('IME Remit (renamed)', $fresh->custom_fields['name_en']);
        $this->assertSame($existingPath, $fresh->custom_fields['logo']);
    }

    public function test_editing_without_a_new_upload_preserves_the_stored_image(): void
    {
        $this->makeAdmin(['remittance.manage']);
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'logo', 'scope' => 'entry', 'label_en' => 'Logo', 'type' => 'image', 'sort_order' => 20]);

        // Pre-store an image path on the entry.
        $existingPath = 'remittance-providers/99/logo.png';
        Storage::disk('public')->put($existingPath, 'fake-bytes');
        $entry = RemittanceEntry::create([
            'custom_fields' => ['name_en' => 'IME Remit', 'logo' => $existingPath],
            'is_active' => true,
        ]);

        // Edit the name only, no new upload.
        Livewire::test(RemittanceEntryForm::class, ['entryId' => $entry->id])
            ->set('custom_fields.name_en', 'IME Remit (renamed)')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $entry->fresh();
        $this->assertSame('IME Remit (renamed)', $fresh->custom_fields['name_en']);
        // The image path must be preserved untouched.
        $this->assertSame($existingPath, $fresh->custom_fields['logo']);
        Storage::disk('public')->assertExists($existingPath);
    }

    public function test_replacing_an_image_deletes_the_old_file(): void
    {
        $this->makeAdmin(['remittance.manage']);
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'logo', 'scope' => 'entry', 'label_en' => 'Logo', 'type' => 'image', 'sort_order' => 20]);

        $entry = RemittanceEntry::create([
            'custom_fields' => ['name_en' => 'IME Remit'],
            'is_active' => true,
        ]);
        $oldPath = "remittance-providers/{$entry->id}/logo.png";
        Storage::disk('public')->put($oldPath, 'old-bytes');
        $entry->update(['custom_fields' => ['name_en' => 'IME Remit', 'logo' => $oldPath]]);

        Livewire::test(RemittanceEntryForm::class, ['entryId' => $entry->id])
            ->set('pendingImages.logo', UploadedFile::fake()->image('new.jpg'))
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $entry->fresh();
        $newPath = $fresh->custom_fields['logo'];
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertExists($newPath);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_deleting_an_image_field_purges_stored_files_and_strips_key(): void
    {
        $this->makeAdmin(['remittance.fields.manage']);
        $def = RemittanceFieldDefinition::create(['key' => 'logo', 'scope' => 'entry', 'label_en' => 'Logo', 'type' => 'image', 'sort_order' => 20]);

        $path = 'remittance-providers/5/logo.png';
        Storage::disk('public')->put($path, 'bytes');
        $entry = RemittanceEntry::create([
            'custom_fields' => ['name_en' => 'IME', 'logo' => $path],
            'is_active' => true,
        ]);

        Livewire::test(RemittanceFieldsPage::class)
            ->call('delete', $def->id);

        // File purged.
        Storage::disk('public')->assertMissing($path);
        // Key stripped from the entry's custom_fields.
        $this->assertArrayNotHasKey('logo', $entry->fresh()->custom_fields);
        // Definition gone.
        $this->assertModelMissing($def);
    }

    public function test_deleting_a_page_scope_field_strips_key_from_page_singleton(): void
    {
        $this->makeAdmin(['remittance.fields.manage']);
        $def = RemittanceFieldDefinition::create(['key' => 'note_ne', 'scope' => 'page', 'label_en' => 'Note NE', 'type' => 'textarea', 'sort_order' => 100]);
        \App\Models\RemittancePage::query()->create(['id' => 1, 'custom_fields' => ['intro_title_en' => 'Remittance', 'note_ne' => 'a note']]);

        Livewire::test(RemittanceFieldsPage::class)
            ->call('delete', $def->id);

        $page = \App\Models\RemittancePage::singleton();
        $this->assertArrayNotHasKey('note_ne', $page->custom_fields);
        $this->assertArrayHasKey('intro_title_en', $page->custom_fields);
        $this->assertModelMissing($def);
    }

    /** @param string[] $permissionNames */
    private function makeAdmin(array $permissionNames): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissionNames as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)), 'group' => 'remittance'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
