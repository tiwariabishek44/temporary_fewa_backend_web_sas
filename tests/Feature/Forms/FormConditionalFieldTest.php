<?php

namespace Tests\Feature\Forms;

use App\Livewire\Admin\Forms\FormBuilder;
use App\Models\AdminUser;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Permission;
use App\Support\Forms\FieldType;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Conditional/dynamic fields — model cast round-trip + FormBuilder save path.
 */
class FormConditionalFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_conditional_json_casts_as_array_round_trip(): void
    {
        $form = Form::factory()->create();
        $field = FormField::factory()->for($form)->create([
            'key' => 'pet_name',
            'conditional_json' => ['source_key' => 'has_pet', 'operator' => 'equals', 'value' => 'yes'],
        ]);

        $fresh = $field->fresh();
        $this->assertIsArray($fresh->conditional_json);
        $this->assertSame('has_pet', $fresh->conditional_json['source_key']);
        $this->assertSame('equals', $fresh->conditional_json['operator']);
        $this->assertSame('yes', $fresh->conditional_json['value']);

        // Null stays null.
        $plain = FormField::factory()->for($form)->create(['key' => 'plain', 'conditional_json' => null]);
        $this->assertNull($plain->fresh()->conditional_json);
    }

    public function test_save_field_persists_a_valid_conditional(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        FormField::factory()->for($form)->create(['key' => 'has_pet', 'type' => FieldType::TEXT, 'label_en' => 'Has pet']);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::TEXT)
            ->set('field.label_en', 'Pet name')
            ->set('field.conditional_json.source_key', 'has_pet')
            ->set('field.conditional_json.operator', 'equals')
            ->set('field.conditional_json.value', 'yes')
            ->call('saveField')
            ->assertHasNoErrors();

        $field = $form->fields()->where('key', 'pet_name')->firstOrFail();
        $this->assertSame(
            ['source_key' => 'has_pet', 'operator' => 'equals', 'value' => 'yes'],
            $field->conditional_json,
        );
    }

    public function test_save_field_rejects_self_reference(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        $existing = FormField::factory()->for($form)->create(['key' => 'topic', 'type' => FieldType::TEXT, 'label_en' => 'Topic']);

        // Editing the field and pointing its condition at its OWN key must fail.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('editField', $existing->id)
            ->set('field.conditional_json.source_key', 'topic')
            ->set('field.conditional_json.operator', 'filled')
            ->call('saveField')
            ->assertHasErrors(['field.conditional_json.source_key']);
    }

    public function test_save_field_rejects_unknown_source_key(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        FormField::factory()->for($form)->create(['key' => 'real', 'type' => FieldType::TEXT, 'label_en' => 'Real']);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::TEXT)
            ->set('field.label_en', 'Dependent')
            ->set('field.conditional_json.source_key', 'ghost')
            ->set('field.conditional_json.operator', 'filled')
            ->call('saveField')
            ->assertHasErrors(['field.conditional_json.source_key']);
    }

    public function test_save_field_requires_value_when_operator_equals(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        FormField::factory()->for($form)->create(['key' => 'plan', 'type' => FieldType::TEXT, 'label_en' => 'Plan']);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::TEXT)
            ->set('field.label_en', 'Coupon')
            ->set('field.conditional_json.source_key', 'plan')
            ->set('field.conditional_json.operator', 'equals')
            ->set('field.conditional_json.value', '')
            ->call('saveField')
            ->assertHasErrors(['field.conditional_json.value']);
    }

    public function test_save_field_clears_conditional_when_no_source_selected(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        FormField::factory()->for($form)->create(['key' => 'src', 'type' => FieldType::TEXT, 'label_en' => 'Src']);
        $field = FormField::factory()->for($form)->create([
            'key' => 'dep',
            'type' => FieldType::TEXT,
            'label_en' => 'Dep',
            'conditional_json' => ['source_key' => 'src', 'operator' => 'filled', 'value' => null],
        ]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('editField', $field->id)
            ->assertSet('field.conditional_json.source_key', 'src')
            ->set('field.conditional_json.source_key', '')
            ->call('saveField')
            ->assertHasNoErrors();

        $this->assertNull($field->fresh()->conditional_json);
    }

    public function test_edit_field_loads_existing_conditional(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        FormField::factory()->for($form)->create(['key' => 'plan', 'type' => FieldType::TEXT, 'label_en' => 'Plan']);
        $field = FormField::factory()->for($form)->create([
            'key' => 'coupon',
            'type' => FieldType::TEXT,
            'label_en' => 'Coupon',
            'conditional_json' => ['source_key' => 'plan', 'operator' => 'equals', 'value' => 'paid'],
        ]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('editField', $field->id)
            ->assertSet('field.conditional_json.source_key', 'plan')
            ->assertSet('field.conditional_json.operator', 'equals')
            ->assertSet('field.conditional_json.value', 'paid');
    }

    public function test_removing_a_source_field_clears_dependent_conditionals(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        $source = FormField::factory()->for($form)->create(['key' => 'plan', 'type' => FieldType::TEXT, 'label_en' => 'Plan']);
        $dependent = FormField::factory()->for($form)->create([
            'key' => 'coupon',
            'type' => FieldType::TEXT,
            'label_en' => 'Coupon',
            'conditional_json' => ['source_key' => 'plan', 'operator' => 'equals', 'value' => 'paid'],
        ]);
        // A field pointing at a DIFFERENT source must be left untouched.
        FormField::factory()->for($form)->create(['key' => 'other_src', 'type' => FieldType::TEXT, 'label_en' => 'Other src']);
        $unrelated = FormField::factory()->for($form)->create([
            'key' => 'unrelated',
            'type' => FieldType::TEXT,
            'label_en' => 'Unrelated',
            'conditional_json' => ['source_key' => 'other_src', 'operator' => 'filled', 'value' => null],
        ]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('removeField', $source->id);

        // The dependent's dangling conditional is cleared (it now always shows).
        $this->assertNull($dependent->fresh()->conditional_json);
        // The unrelated field's conditional is preserved.
        $this->assertSame(
            ['source_key' => 'other_src', 'operator' => 'filled', 'value' => null],
            $unrelated->fresh()->conditional_json,
        );
        // The source field is gone.
        $this->assertDatabaseMissing('form_fields', ['id' => $source->id]);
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
