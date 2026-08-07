<?php

namespace Database\Factories;

use App\Models\Systemic;
use App\Models\Therapeutic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TherapeuticFactory extends Factory
{
    protected $model = Therapeutic::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name'        => ucwords($name),
            'slug'        => Str::slug($name) . '-' . Str::random(4),
            'systemic_id' => Systemic::factory(),
            'is_active'   => true,
            'sort_order'  => 0,
        ];
    }
}
