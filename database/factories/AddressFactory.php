<?php

namespace Database\Factories;

use App\Models\Address;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Address>
 */
class AddressFactory extends Factory
{
    protected $model = Address::class;

    public function definition(): array
    {
        return [
            'addressable_type' => Member::class,
            'addressable_id' => Member::factory(),
            'kind' => Address::KIND_PERMANENT,
            'country_code' => 'NP',
        ];
    }

    public function permanent(): static
    {
        return $this->state(['kind' => Address::KIND_PERMANENT]);
    }

    public function temporary(): static
    {
        return $this->state(['kind' => Address::KIND_TEMPORARY]);
    }
}
