<?php

namespace Database\Factories;

use App\Models\RemittanceFieldDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

class RemittanceFieldDefinitionFactory extends Factory
{
    protected $model = RemittanceFieldDefinition::class;

    public function definition(): array
    {
        return [
            'key' => 'field_'.uniqid(),
            'scope' => 'entry',
            'label_en' => $this->faker->words(2, true),
            'label_ne' => null,
            'type' => 'text',
            'options' => null,
            'allowed_calendars' => null,
            'required' => false,
            'is_default' => false,
            'sort_order' => 0,
        ];
    }

    /** State: a page-scope field definition. */
    public function page(): static
    {
        return $this->state(fn (array $attributes) => ['scope' => 'page']);
    }
}
