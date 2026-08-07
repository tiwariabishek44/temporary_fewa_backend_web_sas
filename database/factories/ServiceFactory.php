<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        return [
            'service_category_id' => null,
            'custom_fields' => null,
            'is_example' => false,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /** State: create and attach a ServiceCategory. */
    public function withCategory(): static
    {
        return $this->state(fn (array $attributes) => [
            'service_category_id' => ServiceCategory::factory(),
        ]);
    }
}
