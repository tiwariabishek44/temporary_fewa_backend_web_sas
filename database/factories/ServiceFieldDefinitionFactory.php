<?php

namespace Database\Factories;

use App\Models\ServiceFieldDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

class ServiceFieldDefinitionFactory extends Factory
{
    protected $model = ServiceFieldDefinition::class;

    public function definition(): array
    {
        return [
            'key' => 'field_'.uniqid(),
            'label_en' => $this->faker->words(2, true),
            'label_ne' => null,
            'type' => 'text',
            'options' => null,
            'required' => false,
            'is_default' => false,
            'sort_order' => 0,
        ];
    }
}
