<?php

namespace Database\Factories;

use App\Models\AssociateType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssociateType>
 */
class AssociateTypeFactory extends Factory
{
    protected $model = AssociateType::class;

    public function definition(): array
    {
        return [
            'name_en' => $this->faker->unique()->words(2, true),
            'name_ne' => null,
            'description_en' => $this->faker->optional()->sentence(),
            'description_ne' => null,
            'placement' => 'home_section',
            'is_active' => true,
            'order_index' => 100,
        ];
    }

    public function inactive(): self
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function placement(string $placement): self
    {
        return $this->state(fn () => ['placement' => $placement]);
    }
}
