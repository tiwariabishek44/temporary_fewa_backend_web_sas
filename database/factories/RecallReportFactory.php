<?php

namespace Database\Factories;

use App\Models\RecallReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class RecallReportFactory extends Factory
{
    protected $model = RecallReport::class;

    public function definition(): array
    {
        $received = $this->faker->numberBetween(50, 500);
        $sold     = $this->faker->numberBetween(0, $received);

        return [
            'user_id' => User::factory(),
            'pharmacy_name' => $this->faker->company(),
            'address' => $this->faker->address(),
            'contact_no' => $this->faker->phoneNumber(),
            'email' => $this->faker->safeEmail(),
            'product_name' => $this->faker->word(),
            'batch_number' => strtoupper($this->faker->bothify('???-####')),
            'received_qty' => $received,
            'sold_qty' => $sold,
            'stock_in_qty' => $received - $sold,
            'returned_qty' => 0,
            'submitted_at' => now(),
        ];
    }
}
