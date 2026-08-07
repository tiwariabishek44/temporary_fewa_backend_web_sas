<?php

namespace Database\Factories;

use App\Models\NewsCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<NewsCategory> */
class NewsCategoryFactory extends Factory
{
    protected $model = NewsCategory::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name_en' => ucwords($name),
            'name_ne' => null,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'order_index' => 100,
            'is_active' => true,
        ];
    }
}
