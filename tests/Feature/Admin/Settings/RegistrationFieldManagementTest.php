<?php

namespace Tests\Feature\Admin\Settings;

use App\Livewire\Admin\Settings\RegistrationFieldManagement;
use App\Livewire\Admin\Settings\SettingsPage;
use App\Models\AdminUser;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\RegistrationField;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * Tenant-admin "Membership Form Fields" editor — restored to /admin/settings on
 * 2026-07-22 with full parity (create / edit / delete field definitions + the
 * per-membership-type requirements matrix).
 *
 * Every test drives the actual Livewire COMPONENT ACTIONS (never seeds the table
 * it then reads) so the writer↔reader path — including the hybrid-JSON i18n
 * mapping — is what is under test.
 */
class RegistrationFieldManagementTest extends TestCase
{
    use RefreshTwoDatabases;

    private function adminWith(array $permissions): AdminUser
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        foreach ($permissions as $name) {
            $permissionId = Permission::where('name', $name)->value('id');
            $admin->permissions()->attach($permissionId);
        }

        return $admin;
    }

    // ---------------------------------------------------------------- create

    public function test_create_persists_the_label_as_hybrid_json_i18n_not_a_plain_string(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(RegistrationFieldManagement::class)
            ->set('newRegistrationField.code', 'business_type')
            ->set('newRegistrationField.field_type', 'text')
            ->set('newRegistrationField.label_en', 'Business Type')
            ->set('newRegistrationField.label_ne', 'व्यवसाय प्रकार')
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        // Row created.
        $field = RegistrationField::query()->where('code', 'business_type')->first();
        $this->assertNotNull($field);

        // The canonical `label` column must be valid JSON i18n — NOT a plain
        // string. A reverted pre-i18n editor would have written 'Business Type'.
        $rawLabel = DB::connection()->table('registration_fields')
            ->where('code', 'business_type')
            ->value('label');

        $decoded = json_decode((string) $rawLabel, true);
        $this->assertIsArray($decoded, 'label must be stored as a JSON map, not a plain string');
        $this->assertSame('Business Type', $decoded['en'] ?? null);
        $this->assertSame('व्यवसाय प्रकार', $decoded['ne'] ?? null);

        // And it reads back correctly through the generated suffix columns.
        $this->assertSame('Business Type', $field->label_en);
        $this->assertSame('व्यवसाय प्रकार', $field->label_ne);
    }

    public function test_create_requires_a_code_and_label(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(RegistrationFieldManagement::class)
            ->set('newRegistrationField.code', '')
            ->set('newRegistrationField.label_en', '')
            ->call('createRegistrationField')
            ->assertHasErrors(['newRegistrationField.code', 'newRegistrationField.label_en']);

        $this->assertSame(0, RegistrationField::query()->count());
    }

    // ------------------------------------------------------------------ edit

    public function test_edit_round_trips_a_label_change(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        // Create through the component (never seed the table we then read).
        Livewire::actingAs($admin, 'admin')
            ->test(RegistrationFieldManagement::class)
            ->set('newRegistrationField.code', 'father_name')
            ->set('newRegistrationField.field_type', 'text')
            ->set('newRegistrationField.label_en', 'Father Name')
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $id = RegistrationField::query()->where('code', 'father_name')->value('id');

        Livewire::actingAs($admin, 'admin')
            ->test(RegistrationFieldManagement::class)
            ->call('editRegistrationField', $id)
            ->assertSet('editingFieldId', $id)
            ->assertSet('editingField.label_en', 'Father Name')
            ->set('editingField.label_en', "Father's Full Name")
            ->set('editingField.label_ne', 'बुबाको पूरा नाम')
            ->call('updateRegistrationField')
            ->assertHasNoErrors()
            ->assertSet('editingFieldId', null);

        $field = RegistrationField::query()->find($id);
        $this->assertSame("Father's Full Name", $field->label_en);
        $this->assertSame('बुबाको पूरा नाम', $field->label_ne);

        // Still hybrid JSON after the update — never a plain string.
        $rawLabel = DB::connection()->table('registration_fields')->where('id', $id)->value('label');
        $decoded = json_decode((string) $rawLabel, true);
        $this->assertIsArray($decoded);
        $this->assertSame("Father's Full Name", $decoded['en'] ?? null);
    }

    // ---------------------------------------------------------------- delete

    public function test_delete_removes_the_field(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(RegistrationFieldManagement::class)
            ->set('newRegistrationField.code', 'temp_field')
            ->set('newRegistrationField.label_en', 'Temp')
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $id = RegistrationField::query()->where('code', 'temp_field')->value('id');
        $this->assertNotNull($id);

        Livewire::actingAs($admin, 'admin')
            ->test(RegistrationFieldManagement::class)
            ->call('deleteRegistrationField', $id);

        $this->assertNull(RegistrationField::query()->find($id));
    }

    // ---------------------------------------------------- requirements matrix

    public function test_toggle_requires_field_for_one_membership_type_only(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        $typeA = MembershipType::factory()->create(['is_active' => true]);
        $typeB = MembershipType::factory()->create(['is_active' => true]);

        // Create the target field + a control field via the component.
        $component = Livewire::actingAs($admin, 'admin')->test(RegistrationFieldManagement::class);
        $component->set('newRegistrationField.code', 'field_one')
            ->set('newRegistrationField.label_en', 'Field One')
            ->call('createRegistrationField')
            ->assertHasNoErrors();
        $component->set('newRegistrationField.code', 'field_two')
            ->set('newRegistrationField.label_en', 'Field Two')
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $fieldOne = RegistrationField::query()->where('code', 'field_one')->firstOrFail();
        $fieldTwo = RegistrationField::query()->where('code', 'field_two')->firstOrFail();

        // Toggle field_one ON for membership type A only.
        $component->call('toggleRegistrationField', $fieldOne->id, $typeA->id);

        $fieldOne->refresh();
        $fieldTwo->refresh();

        // Only A's requirement for field_one flipped on.
        $this->assertTrue($fieldOne->appliesTo($typeA->id), 'field_one should be required for A');
        $this->assertFalse($fieldOne->appliesTo($typeB->id), 'field_one must NOT be required for B');
        // The control field is untouched.
        $this->assertFalse($fieldTwo->appliesTo($typeA->id));
        $this->assertFalse($fieldTwo->appliesTo($typeB->id));

        // Toggling again removes A (and never touches B).
        $component->call('toggleRegistrationField', $fieldOne->id, $typeA->id);
        $fieldOne->refresh();
        $this->assertFalse($fieldOne->appliesTo($typeA->id));
        $this->assertFalse($fieldOne->appliesTo($typeB->id));
    }

    public function test_toggle_preserves_other_types_assignments_on_the_same_field(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        $typeA = MembershipType::factory()->create(['is_active' => true]);
        $typeB = MembershipType::factory()->create(['is_active' => true]);

        $component = Livewire::actingAs($admin, 'admin')->test(RegistrationFieldManagement::class);
        $component->set('newRegistrationField.code', 'shared_field')
            ->set('newRegistrationField.label_en', 'Shared')
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $field = RegistrationField::query()->where('code', 'shared_field')->firstOrFail();

        $component->call('toggleRegistrationField', $field->id, $typeA->id);
        $component->call('toggleRegistrationField', $field->id, $typeB->id);

        $field->refresh();
        $this->assertTrue($field->appliesTo($typeA->id));
        $this->assertTrue($field->appliesTo($typeB->id));

        // Removing A leaves B intact.
        $component->call('toggleRegistrationField', $field->id, $typeA->id);
        $field->refresh();
        $this->assertFalse($field->appliesTo($typeA->id));
        $this->assertTrue($field->appliesTo($typeB->id));
    }

    // ------------------------------------------------------- permission gate

    public function test_admin_with_permission_can_load_and_mutate(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(RegistrationFieldManagement::class)
            ->assertOk()
            ->set('newRegistrationField.code', 'permitted_field')
            ->set('newRegistrationField.label_en', 'Permitted')
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $this->assertNotNull(RegistrationField::query()->where('code', 'permitted_field')->first());
    }

    public function test_admin_without_permission_cannot_mount(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(RegistrationFieldManagement::class)
            ->assertForbidden();
    }

    public function test_admin_without_permission_cannot_create(): void
    {
        // Seed permissions so the ability EXISTS, but do not grant it — proves the
        // block is the gate, not a missing permission row.
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(RegistrationFieldManagement::class)
            ->assertForbidden();

        $this->assertSame(0, RegistrationField::query()->count());
    }

    // ------------------------------------------------- tab wiring / smoke

    /**
     * Proves the ALLOWED_TABS entry + the settings-page render arm line up: the
     * parent SettingsPage accepts `registration-fields`, and rendering it mounts
     * and renders the nested component (its heading appears). Livewire::test does
     * a full render including nested `@livewire` children, so this exercises the
     * blade arm end to end — the tenant-route binding needed for a raw HTTP GET
     * is what SettingsPageModuleTabGateTest documents avoiding, so this mirrors
     * that repo-idiomatic approach.
     */
    public function test_settings_page_renders_the_registration_fields_tab(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(SettingsPage::class, ['tab' => 'registration-fields'])
            ->assertSet('activeTab', 'registration-fields')
            ->assertSee(__('settings.registration_fields.heading'))
            ->assertSee(__('settings.registration_fields.tabs.requirements'));
    }

    public function test_settings_page_tab_strip_exposes_the_registration_fields_button(): void
    {
        $admin = $this->adminWith(['settings.manage']);

        $html = Livewire::actingAs($admin, 'admin')
            ->test(SettingsPage::class)
            ->html();

        $this->assertStringContainsString("setTab('registration-fields')", $html);
        $this->assertStringContainsString(__('settings.page.tabs.registration_fields'), $html);
    }
}
