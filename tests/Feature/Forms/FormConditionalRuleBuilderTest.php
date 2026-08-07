<?php

namespace Tests\Feature\Forms;

use App\Http\Requests\Web\PublicFormSubmitRequest;
use App\Models\Form;
use App\Models\FormField;
use App\Services\Forms\FormValidationRuleBuilder;
use App\Support\Forms\FieldType;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Validator;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Conditional/dynamic fields — server-side authority.
 *
 * A field carrying a `conditional_json` is EXCLUDED from validation (neither
 * required nor validated, and any stray posted value is dropped) when its
 * condition is NOT met against the submitted answers; when the condition IS met
 * it behaves exactly as a normal field. A field with no conditional is unchanged.
 *
 * We drive the builder through a real Validator (with the bound request so
 * `request()->input('answers.*')` resolves) — the same path PublicFormSubmitRequest
 * takes — so excludeIf's closure reads the live submitted answers.
 */
class FormConditionalRuleBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function builder(): FormValidationRuleBuilder
    {
        return app(FormValidationRuleBuilder::class);
    }

    /**
     * Bind a PublicFormSubmitRequest carrying the given answers as the current
     * request so the builder's excludeIf closure reads them via request().
     */
    private function bindRequestWithAnswers(Form $form, array $answers): void
    {
        $request = PublicFormSubmitRequest::create('/forms/'.$form->slug, 'POST', [
            'answers' => $answers,
        ]);

        $route = new RoutingRoute(['POST'], 'forms/{form}', []);
        $route->bind($request);
        $route->setParameter('form', $form);
        $request->setRouteResolver(fn () => $route);
        $request->setContainer(app());

        app()->instance('request', $request);
    }

    /**
     * Validate $answers against the form's compiled rules. Returns the validator
     * so callers can assert pass/fail + the validated payload.
     */
    private function validate(Form $form, array $answers): \Illuminate\Validation\Validator
    {
        $this->bindRequestWithAnswers($form, $answers);

        $rules = $this->builder()->build($form->fresh()->load('fields'));

        return Validator::make(['answers' => $answers], $rules);
    }

    public function test_required_conditional_field_is_excluded_when_condition_not_met(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'has_pet', 'type' => FieldType::TEXT]);
        // Required, but only shown when `has_pet` is filled.
        FormField::factory()->for($form)->create([
            'key' => 'pet_name',
            'type' => FieldType::TEXT,
            'is_required' => true,
            'conditional_json' => ['source_key' => 'has_pet', 'operator' => 'filled', 'value' => null],
        ]);

        // has_pet is empty ⇒ pet_name's condition is NOT met ⇒ excluded.
        $validator = $this->validate($form, ['has_pet' => '']);

        $this->assertFalse($validator->fails(), 'A hidden required field must not block submission.');
        // Its stray value is dropped from the validated set.
        $this->assertArrayNotHasKey('pet_name', $validator->validated()['answers'] ?? []);
    }

    public function test_stray_value_of_hidden_conditional_field_is_dropped(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'has_pet', 'type' => FieldType::TEXT]);
        FormField::factory()->for($form)->create([
            'key' => 'pet_name',
            'type' => FieldType::TEXT,
            'conditional_json' => ['source_key' => 'has_pet', 'operator' => 'filled', 'value' => null],
        ]);

        // Condition not met, yet a value sneaks in — it must be excluded.
        $validator = $this->validate($form, ['has_pet' => '', 'pet_name' => 'Rex']);

        $this->assertFalse($validator->fails());
        $this->assertArrayNotHasKey('pet_name', $validator->validated()['answers'] ?? []);
    }

    public function test_required_conditional_field_is_enforced_when_condition_met_filled(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'has_pet', 'type' => FieldType::TEXT]);
        FormField::factory()->for($form)->create([
            'key' => 'pet_name',
            'type' => FieldType::TEXT,
            'is_required' => true,
            'conditional_json' => ['source_key' => 'has_pet', 'operator' => 'filled', 'value' => null],
        ]);

        // has_pet filled ⇒ condition met ⇒ pet_name required again ⇒ missing fails.
        $validator = $this->validate($form, ['has_pet' => 'yes']);
        $this->assertTrue($validator->fails(), 'A visible required field must be enforced.');
        $this->assertArrayHasKey('answers.pet_name', $validator->errors()->messages());

        // Supplying it passes and keeps the value.
        $ok = $this->validate($form, ['has_pet' => 'yes', 'pet_name' => 'Rex']);
        $this->assertFalse($ok->fails());
        $this->assertSame('Rex', $ok->validated()['answers']['pet_name']);
    }

    public function test_equals_operator_gate(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'plan', 'type' => FieldType::TEXT]);
        FormField::factory()->for($form)->create([
            'key' => 'coupon',
            'type' => FieldType::TEXT,
            'is_required' => true,
            'conditional_json' => ['source_key' => 'plan', 'operator' => 'equals', 'value' => 'paid'],
        ]);

        // plan != 'paid' ⇒ excluded ⇒ passes without coupon.
        $this->assertFalse($this->validate($form, ['plan' => 'free'])->fails());

        // plan == 'paid' ⇒ enforced ⇒ missing coupon fails.
        $this->assertTrue($this->validate($form, ['plan' => 'paid'])->fails());

        // plan == 'paid' with coupon ⇒ passes.
        $this->assertFalse($this->validate($form, ['plan' => 'paid', 'coupon' => 'X'])->fails());
    }

    public function test_choice_source_with_checkbox_uses_contains_semantics(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'topics',
            'type' => FieldType::CHECKBOX,
            'options_json' => [
                ['value' => 'sports', 'label_en' => 'Sports'],
                ['value' => 'music', 'label_en' => 'Music'],
            ],
        ]);
        FormField::factory()->for($form)->create([
            'key' => 'team',
            'type' => FieldType::TEXT,
            'is_required' => true,
            // Show only when the checkbox group CONTAINS 'sports'.
            'conditional_json' => ['source_key' => 'topics', 'operator' => 'equals', 'value' => 'sports'],
        ]);

        // 'sports' not selected ⇒ excluded ⇒ passes.
        $this->assertFalse($this->validate($form, ['topics' => ['music']])->fails());

        // 'sports' selected ⇒ enforced ⇒ missing team fails.
        $this->assertTrue($this->validate($form, ['topics' => ['sports', 'music']])->fails());

        // filled operator against a checkbox: a non-empty array counts as filled.
        $form2 = Form::factory()->published()->create();
        FormField::factory()->for($form2)->create([
            'key' => 'topics',
            'type' => FieldType::CHECKBOX,
            'options_json' => [['value' => 'a', 'label_en' => 'A']],
        ]);
        FormField::factory()->for($form2)->create([
            'key' => 'detail',
            'type' => FieldType::TEXT,
            'is_required' => true,
            'conditional_json' => ['source_key' => 'topics', 'operator' => 'filled', 'value' => null],
        ]);

        $this->assertFalse($this->validate($form2, ['topics' => []])->fails());
        $this->assertTrue($this->validate($form2, ['topics' => ['a']])->fails());
    }

    public function test_field_without_conditional_behaves_as_before(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'name', 'type' => FieldType::TEXT, 'is_required' => true,
        ]);

        $this->assertTrue($this->validate($form, [])->fails());
        $this->assertFalse($this->validate($form, ['name' => 'Ram'])->fails());
    }

    public function test_conditional_excludes_nested_location_subkeys_when_not_met(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'need_addr', 'type' => FieldType::TEXT]);
        FormField::factory()->for($form)->create([
            'key' => 'where',
            'type' => FieldType::LOCATION,
            'is_required' => true,
            'settings_json' => ['deepest_level' => 'local_level'],
            'conditional_json' => ['source_key' => 'need_addr', 'operator' => 'filled', 'value' => null],
        ]);

        // Condition not met ⇒ none of the province/district/local sub-keys required.
        $validator = $this->validate($form, ['need_addr' => '']);
        $this->assertFalse($validator->fails(), 'Hidden required location must not block submission.');
    }

    public function test_chained_condition_propagates_across_the_chain(): void
    {
        // A → B → C chain: B shows only when A is filled; C (required) shows only
        // when B equals 'go'. Server authority: each excludeIf reads the live
        // submitted answer of its OWN source independently, so the chain resolves
        // correctly regardless of field/DOM order.
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'a', 'type' => FieldType::TEXT, 'sort_order' => 0]);
        FormField::factory()->for($form)->create([
            'key' => 'b',
            'type' => FieldType::TEXT,
            'sort_order' => 10,
            'conditional_json' => ['source_key' => 'a', 'operator' => 'filled', 'value' => null],
        ]);
        FormField::factory()->for($form)->create([
            'key' => 'c',
            'type' => FieldType::TEXT,
            'is_required' => true,
            'sort_order' => 20,
            'conditional_json' => ['source_key' => 'b', 'operator' => 'equals', 'value' => 'go'],
        ]);

        // A empty ⇒ B excluded; B has no value ⇒ C's equals('go') unmet ⇒ C
        // excluded. Submitting just an empty A passes (nothing required surfaces).
        $this->assertFalse($this->validate($form, ['a' => ''])->fails());

        // A filled, B != 'go' ⇒ C still excluded ⇒ passes without C.
        $this->assertFalse($this->validate($form, ['a' => 'x', 'b' => 'stop'])->fails());

        // A filled, B == 'go' ⇒ C's condition met ⇒ C required ⇒ missing C fails.
        $this->assertTrue($this->validate($form, ['a' => 'x', 'b' => 'go'])->fails());

        // …and supplying C passes the whole chain.
        $this->assertFalse($this->validate($form, ['a' => 'x', 'b' => 'go', 'c' => 'done'])->fails());
    }
}
