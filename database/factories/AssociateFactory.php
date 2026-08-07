<?php

namespace Database\Factories;

use App\Models\Associate;
use App\Models\AssociateType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Associate>
 */
class AssociateFactory extends Factory
{
    protected $model = Associate::class;

    public function definition(): array
    {
        return [
            'associate_type_id' => AssociateType::factory(),
            'name_en' => $this->faker->company(),
            'name_ne' => null,
            'logo_path' => 'placeholders/600_100_paceholder.png',
            'logo_alt_en' => $this->faker->company().' logo',
            'logo_alt_ne' => null,
            'link_url' => $this->faker->optional()->url(),
            'is_active' => true,
            'order_index' => 10,
        ];
    }

    public function inactive(): self
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
