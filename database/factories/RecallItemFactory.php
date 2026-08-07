<?php

namespace Database\Factories;

use App\Models\RecallItem;
use App\Models\RecallNotice;
use Illuminate\Database\Eloquent\Factories\Factory;

class RecallItemFactory extends Factory
{
    protected $model = RecallItem::class;

    public function definition(): array
    {
        return [
            'recall_notice_id' => RecallNotice::factory(),
            'medicine_name' => $this->faker->word() . ' ' . $this->faker->numberBetween(100, 999) . 'mg',
            'batch_number' => strtoupper($this->faker->bothify('???-####')),
            'mfg_date' => now()->subYear()->toDateString(),
            'exp_date' => now()->addYear()->toDateString(),
            'manufacturer_name' => $this->faker->company(),
            'order_index' => 0,
        ];
    }
}
