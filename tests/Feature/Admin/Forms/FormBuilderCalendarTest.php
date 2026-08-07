<?php

namespace Tests\Feature\Admin\Forms;

use App\Livewire\Admin\Forms\FormBuilder;
use App\Models\AdminUser;
use App\Models\Form;
use App\Models\Permission;
use App\Support\Forms\FieldType;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 2a-1 — FormBuilder: allowed_calendars multi-select for date fields.
 *
 * Mirrors FormBuilderTest (tests/Feature/Forms/FormBuilderTest.php) for
 * auth setup (admin guard + form_generator permissions) and Livewire testing
 * conventions.
 */
class FormBuilderCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_date_field_with_both_calendars_persists_allowed_calendars(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::DATE)
            ->set('field.label_en', 'Birth Date')
            ->set('field.settings_json.allowed_calendars', ['ad', 'bs'])
            ->call('saveField')
            ->assertHasNoErrors();

        $field = $form->fields()->firstOrFail();
        $this->assertSame(['ad', 'bs'], $field->settings_json['allowed_calendars']);
    }

    public function test_date_field_with_single_calendar_persists_correctly(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::DATE)
            ->set('field.label_en', 'Event Date')
            ->set('field.settings_json.allowed_calendars', ['bs'])
            ->call('saveField')
            ->assertHasNoErrors();

        $field = $form->fields()->firstOrFail();
        $this->assertSame(['bs'], $field->settings_json['allowed_calendars']);
    }

    public function test_non_date_field_has_no_allowed_calendars_in_settings(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::TEXT)
            ->set('field.label_en', 'Full Name')
            ->set('field.settings_json.allowed_calendars', ['ad', 'bs'])
            ->call('saveField')
            ->assertHasNoErrors();

        $field = $form->fields()->firstOrFail();
        // compactSettings() returns [] for non-date types, so settings_json
        // should be null (persisted as null when compact returns empty).
        $this->assertArrayNotHasKey(
            'allowed_calendars',
            $field->settings_json ?? [],
            'Non-date fields must not carry allowed_calendars in settings_json.',
        );
    }

    public function test_invalid_calendar_value_is_rejected_by_validation(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::DATE)
            ->set('field.label_en', 'Date Field')
            ->set('field.settings_json.allowed_calendars', ['AD'])  // uppercase — invalid
            ->call('saveField')
            ->assertHasErrors(['field.settings_json.allowed_calendars.*']);
    }

    public function test_editing_date_field_updates_allowed_calendars(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        // Persist a date field with allowed_calendars = ['ad'].
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::DATE)
            ->set('field.label_en', 'Event Date')
            ->set('field.settings_json.allowed_calendars', ['ad'])
            ->call('saveField')
            ->assertHasNoErrors();

        $field = $form->fields()->firstOrFail();
        $this->assertSame(['ad'], $field->settings_json['allowed_calendars']);

        // Load it back into the modal buffer via editField and verify the
        // buffer contains the persisted value (blankSettings-merge keeps it).
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('editField', $field->id)
            ->assertSet('field.settings_json.allowed_calendars', ['ad'])
            // Change to ['bs'] and save.
            ->set('field.settings_json.allowed_calendars', ['bs'])
            ->call('saveField')
            ->assertHasNoErrors();

        // Re-fetch from DB and confirm the update persisted.
        $field->refresh();
        $this->assertSame(['bs'], $field->settings_json['allowed_calendars']);
    }

    public function test_empty_allowed_calendars_produces_no_settings_key(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        // Empty array = no preference; compactSettings returns [] which
        // maps to null settings_json on persistence.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::DATE)
            ->set('field.label_en', 'Date Field')
            ->set('field.settings_json.allowed_calendars', [])
            ->call('saveField')
            ->assertHasNoErrors();

        $field = $form->fields()->firstOrFail();
        $this->assertArrayNotHasKey(
            'allowed_calendars',
            $field->settings_json ?? [],
            'Empty allowed_calendars must not persist — compact returns [] → null settings_json.',
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)),
                    'group' => 'form_generator',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
