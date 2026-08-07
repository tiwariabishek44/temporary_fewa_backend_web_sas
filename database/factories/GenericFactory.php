<?php

namespace Database\Factories;

use App\Models\Generic;
use App\Models\Therapeutic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class GenericFactory extends Factory
{
    protected $model = Generic::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->word() . ' ' . $this->faker->word();

        return [
            'name'      => ucwords($name),
            'slug'      => Str::slug($name) . '-' . Str::random(4),
            'is_active' => true,
        ];
    }

    /**
     * Attach therapeutic classes through the generic_therapeutic pivot. The
     * first is marked primary. (There is no therapeutic_id column any more.)
     */
    public function withTherapeutics(Therapeutic ...$therapeutics): static
    {
        return $this->afterCreating(function (Generic $generic) use ($therapeutics) {
            foreach ($therapeutics as $i => $therapeutic) {
                $generic->therapeutics()->attach($therapeutic->id, ['is_primary' => $i === 0]);
            }
        });
    }
}
