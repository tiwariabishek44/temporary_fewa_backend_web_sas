<?php

namespace Database\Factories;

use App\Models\AccountingCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AccountingCategory>
 */
class AccountingCategoryFactory extends Factory
{
    protected $model = AccountingCategory::class;

    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'type' => fake()->randomElement([AccountingCategory::TYPE_INCOME, AccountingCategory::TYPE_EXPENSE]),
            'name_en' => ucwords($name),
            'name_ne' => null,
            'slug' => Str::slug($name).'-'.Str::random(5),
            'parent_id' => null,
            'color' => fake()->hexColor(),
            'icon' => null,
            'order_index' => fake()->numberBetween(1, 500),
            'is_active' => true,
            'is_system' => false,
        ];
    }

    public function income(): static
    {
        return $this->state(['type' => AccountingCategory::TYPE_INCOME]);
    }

    public function expense(): static
    {
        return $this->state(['type' => AccountingCategory::TYPE_EXPENSE]);
    }

    public function system(): static
    {
        return $this->state(['is_system' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function membershipIncome(): static
    {
        return $this->state([
            'type' => AccountingCategory::TYPE_INCOME,
            'name_en' => 'Membership Income',
            'name_ne' => 'सदस्यता आय',
            'slug' => AccountingCategory::SLUG_MEMBERSHIP_INCOME,
            'is_system' => true,
        ]);
    }
}
