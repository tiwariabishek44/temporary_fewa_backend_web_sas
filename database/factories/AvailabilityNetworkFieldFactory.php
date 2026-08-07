<?php

namespace Database\Factories;

use App\Models\AvailabilityNetworkField;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AvailabilityNetworkFieldFactory extends Factory
{
    protected $model = AvailabilityNetworkField::class;

    public function definition(): array
    {
        $label = $this->faker->unique()->words(2, true);

        return [
            'key' => Str::slug($label, '_'),
            'type' => 'text',
            'label_en' => ucfirst($label),
            'is_required' => false,
            'sort_order' => 10,
        ];
    }
}
