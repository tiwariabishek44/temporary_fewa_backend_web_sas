<?php

namespace Tests\Unit\Modules\Professionals;

use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;
use App\Services\Professionals\ProfessionalFieldValidator;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ProfessionalFieldValidatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_builds_required_text_rule(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $cat->id,
            'key' => 'specialization',
            'type' => 'text',
            'required' => true,
        ]);

        $rules = app(ProfessionalFieldValidator::class)->rulesFor($cat);

        $this->assertSame(['required', 'string', 'max:1000'], $rules['custom_fields.specialization']);
    }

    public function test_builds_optional_select_rule(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $cat->id,
            'key' => 'shift',
            'type' => 'select',
            'required' => false,
            'options' => [['value' => 'day', 'label' => 'Day'], ['value' => 'night', 'label' => 'Night']],
        ]);

        $rules = app(ProfessionalFieldValidator::class)->rulesFor($cat);

        $this->assertSame(['nullable', 'in:day,night'], $rules['custom_fields.shift']);
    }

    public function test_builds_file_rule(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $cat->id,
            'key' => 'license_scan',
            'type' => 'file',
            'required' => true,
        ]);

        $rules = app(ProfessionalFieldValidator::class)->rulesFor($cat);

        $this->assertSame(['required', 'file', 'max:5120'], $rules['custom_fields.license_scan']);
    }
}
