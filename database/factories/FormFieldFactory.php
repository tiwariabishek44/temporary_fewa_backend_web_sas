<?php

namespace Database\Factories;

use App\Models\Form;
use App\Models\FormField;
use App\Support\Forms\FieldType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FormField>
 */
class FormFieldFactory extends Factory
{
    protected $model = FormField::class;

    public function definition(): array
    {
        return [
            'form_id' => Form::factory(),
            'key' => 'field_'.Str::lower(Str::random(8)),
            'type' => FieldType::TEXT,
            'label_en' => ucfirst($this->faker->unique()->words(2, true)),
            'label_ne' => null,
            'placeholder_en' => null,
            'help_en' => null,
            'options_json' => null,
            'validation_json' => null,
            'is_required' => false,
            'settings_json' => null,
            'sort_order' => 0,
        ];
    }

    public function required(): self
    {
        return $this->state(['is_required' => true]);
    }

    public function ofType(string $type): self
    {
        return $this->state(['type' => $type]);
    }
}
