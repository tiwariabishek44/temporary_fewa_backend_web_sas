<?php

namespace Database\Factories;

use App\Models\Indication;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class IndicationFactory extends Factory
{
    protected $model = Indication::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name'      => ucwords($name),
            'slug'      => Str::slug($name) . '-' . Str::random(4),
            'is_active' => true,
        ];
    }
}
