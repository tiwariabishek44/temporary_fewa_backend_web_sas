<?php

namespace Database\Factories;

use App\Models\RemittanceEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

class RemittanceEntryFactory extends Factory
{
    protected $model = RemittanceEntry::class;

    public function definition(): array
    {
        return [
            'custom_fields' => null,
            'is_example' => false,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
