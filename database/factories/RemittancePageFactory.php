<?php

namespace Database\Factories;

use App\Models\RemittancePage;
use Illuminate\Database\Eloquent\Factories\Factory;

class RemittancePageFactory extends Factory
{
    protected $model = RemittancePage::class;

    public function definition(): array
    {
        return [
            'custom_fields' => null,
        ];
    }
}
