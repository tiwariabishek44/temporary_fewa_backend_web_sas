<?php

namespace Database\Factories;

use App\Models\AvailabilityNetwork;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AvailabilityNetworkFactory extends Factory
{
    protected $model = AvailabilityNetwork::class;

    public function definition(): array
    {
        $title = $this->faker->unique()->words(2, true);

        return [
            'slug' => Str::slug($title).'-'.$this->faker->unique()->numberBetween(1, 99999),
            'title_en' => ucfirst($title).' Network',
            'title_ne' => null,
            'description_en' => $this->faker->sentence(),
            'status' => 'draft',
            'business_source' => 'business_listings',
            'settings' => null,
            'created_by' => null,
        ];
    }
}
