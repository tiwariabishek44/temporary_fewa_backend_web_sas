<?php

namespace Database\Factories;

use App\Models\Systemic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class SystemicFactory extends Factory
{
    protected $model = Systemic::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name'       => ucwords($name),
            'slug'       => Str::slug($name) . '-' . Str::random(4),
            'parent_id'  => null,
            'is_active'  => true,
            'sort_order' => 0,
        ];
    }
}
