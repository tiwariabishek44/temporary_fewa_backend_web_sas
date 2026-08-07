<?php
// tests/Unit/Modules/Services/ServiceFieldValidatorTest.php
namespace Tests\Unit\Modules\Services;

use App\Models\ServiceFieldDefinition;
use App\Services\Services\ServiceFieldValidator;
use Tests\TestCase;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;

class ServiceFieldValidatorTest extends TestCase
{
    use RefreshDatabase;

    private function def(array $o): ServiceFieldDefinition
    {
        return ServiceFieldDefinition::create(array_merge([
            'key' => 'k', 'label_en' => 'L', 'type' => 'text',
            'required' => false, 'is_default' => false, 'sort_order' => 0,
        ], $o));
    }

    public function test_required_text_rule(): void
    {
        $this->def(['key' => 'title_en', 'type' => 'text', 'required' => true]);
        $rules = (new ServiceFieldValidator())->rulesFor();
        $this->assertSame(['required', 'string', 'max:1000'], $rules['custom_fields.title_en']);
    }

    public function test_optional_textarea_and_number_and_date_and_boolean(): void
    {
        $this->def(['key' => 'desc', 'type' => 'textarea']);
        $this->def(['key' => 'fees', 'type' => 'number']);
        $this->def(['key' => 'on', 'type' => 'date']);
        $this->def(['key' => 'flag', 'type' => 'boolean']);
        $rules = (new ServiceFieldValidator())->rulesFor();
        $this->assertSame(['nullable', 'string', 'max:10000'], $rules['custom_fields.desc']);
        $this->assertSame(['nullable', 'numeric'], $rules['custom_fields.fees']);
        $this->assertSame(['nullable', 'date'], $rules['custom_fields.on']);
        $this->assertSame(['nullable', 'boolean'], $rules['custom_fields.flag']);
    }

    public function test_select_uses_in_rule_from_options(): void
    {
        $this->def(['key' => 'pri', 'type' => 'select', 'required' => true,
            'options' => [['value' => 'high', 'label_en' => 'High'], ['value' => 'low', 'label_en' => 'Low']]]);
        $rules = (new ServiceFieldValidator())->rulesFor();
        $this->assertSame(['required', 'string', 'in:high,low'], $rules['custom_fields.pri']);
    }

    public function test_select_with_no_options_does_not_emit_broken_in_rule(): void
    {
        $this->def(['key' => 'empty_sel', 'type' => 'select', 'options' => []]);
        $rules = (new ServiceFieldValidator())->rulesFor();
        // must NOT contain a bare 'in:' that rejects everything
        $this->assertNotContains('in:', $rules['custom_fields.empty_sel']);
        $this->assertSame(['nullable', 'string'], $rules['custom_fields.empty_sel']);
    }

    public function test_multiselect_validates_array_and_each_element(): void
    {
        $this->def(['key' => 'tags', 'type' => 'multiselect',
            'options' => [['value' => 'a', 'label_en' => 'A'], ['value' => 'b', 'label_en' => 'B']]]);
        $rules = (new ServiceFieldValidator())->rulesFor();
        $this->assertSame(['nullable', 'array'], $rules['custom_fields.tags']);
        $this->assertSame(['string', 'in:a,b'], $rules['custom_fields.tags.*']);
    }
}
