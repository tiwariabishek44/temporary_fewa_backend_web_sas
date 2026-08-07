<?php

namespace Tests\Feature\Admin\Remittance;

use App\Livewire\Admin\Remittance\RemittanceEntryForm;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemittanceEntryFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_required_field_is_enforced(): void
    {
        $this->makeAdmin('remittance.manage');
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);

        Livewire::test(RemittanceEntryForm::class)
            ->set('custom_fields.name_en', '')
            ->call('save')
            ->assertHasErrors('custom_fields.name_en');

        $this->assertSame(0, RemittanceEntry::count());
    }

    public function test_invalid_color_is_rejected(): void
    {
        $this->makeAdmin('remittance.manage');
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'badge_color', 'scope' => 'entry', 'label_en' => 'Colour', 'type' => 'color', 'sort_order' => 20]);

        Livewire::test(RemittanceEntryForm::class)
            ->set('custom_fields.name_en', 'IME')
            ->set('custom_fields.badge_color', 'not-a-hex')
            ->call('save')
            ->assertHasErrors('custom_fields.badge_color');
    }

    public function test_invalid_url_is_rejected(): void
    {
        $this->makeAdmin('remittance.manage');
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'website', 'scope' => 'entry', 'label_en' => 'Website', 'type' => 'url', 'sort_order' => 20]);

        Livewire::test(RemittanceEntryForm::class)
            ->set('custom_fields.name_en', 'IME')
            ->set('custom_fields.website', 'not a url')
            ->call('save')
            ->assertHasErrors('custom_fields.website');
    }

    public function test_valid_entry_saves_and_redirects(): void
    {
        $this->makeAdmin('remittance.manage');
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'badge_color', 'scope' => 'entry', 'label_en' => 'Colour', 'type' => 'color', 'sort_order' => 20]);

        Livewire::test(RemittanceEntryForm::class)
            ->set('custom_fields.name_en', 'IME Remit')
            ->set('custom_fields.badge_color', '#D32F2F')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.remittance.entries'));

        $entry = RemittanceEntry::first();
        $this->assertSame('IME Remit', $entry->custom_fields['name_en']);
        $this->assertSame('#D32F2F', $entry->custom_fields['badge_color']);
    }

    public function test_edit_mode_hydrates_existing_entry_via_int_mount(): void
    {
        $this->makeAdmin('remittance.manage');
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        $entry = RemittanceEntry::create([
            'custom_fields' => ['name_en' => 'Existing Provider'],
            'is_active' => true,
        ]);

        Livewire::test(RemittanceEntryForm::class, ['entryId' => $entry->id])
            ->assertSet('entryId', $entry->id)
            ->assertSet('custom_fields.name_en', 'Existing Provider');
    }

    private function makeAdmin(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)), 'group' => 'remittance'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
