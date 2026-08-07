<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\IdCardTemplate>
 */
class IdCardTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => $this->faker->words(3, true),
            'slug' => Str::slug($this->faker->unique()->words(3, true)),
            'preset_key' => 'horizontal',
            'source' => 'svg',
            'layout_key' => 'horizontal-photo-left',
            'is_default' => false,
            'width' => 1012,
            'height' => 638,
            'has_back' => false,
        ];
    }
}
