<?php

namespace Tests\Feature\Forms;

use App\Http\Controllers\Web\PublicFormController;
use App\Models\Form;
use App\Models\FormField;
use App\Support\Forms\FieldType;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Conditional/dynamic fields — public render carries the data-* hooks the
 * vanilla JS engine reads to toggle visibility.
 */
class FormConditionalRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_conditional_field_wrapper_carries_data_condition_attributes(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'plan', 'type' => FieldType::TEXT]);
        FormField::factory()->for($form)->create([
            'key' => 'coupon',
            'type' => FieldType::TEXT,
            'sort_order' => 10,
            'conditional_json' => ['source_key' => 'plan', 'operator' => 'equals', 'value' => 'paid'],
        ]);

        view()->share('errors', new \Illuminate\Support\ViewErrorBag);

        $html = app(PublicFormController::class)->show($form->fresh())->render();

        // Every field wrapper is keyed.
        $this->assertStringContainsString('data-field-key="plan"', $html);
        $this->assertStringContainsString('data-field-key="coupon"', $html);

        // The conditional field carries the rule attributes.
        $this->assertStringContainsString('data-condition-source="plan"', $html);
        $this->assertStringContainsString('data-condition-operator="equals"', $html);
        $this->assertStringContainsString('data-condition-value="paid"', $html);
    }

    public function test_non_conditional_field_has_key_but_no_condition_attributes(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'name', 'type' => FieldType::TEXT]);

        view()->share('errors', new \Illuminate\Support\ViewErrorBag);

        $html = app(PublicFormController::class)->show($form->fresh())->render();

        $this->assertStringContainsString('data-field-key="name"', $html);
        $this->assertStringNotContainsString('data-condition-source', $html);
    }
}
