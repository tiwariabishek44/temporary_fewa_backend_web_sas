<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Medicine>
 */
class MedicineFactory extends Factory
{
    protected $model = Medicine::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->word().' '.$this->faker->randomNumber(3);

        return [
            'name' => ucfirst($name),
            'slug' => Str::slug($name).'-'.Str::random(4),
            'strength' => $this->faker->randomElement(['250mg', '500mg', '5mg/ml', '100mg']),
            'company_id' => Company::factory(),
            'generic_id' => Generic::factory(),
            'is_active' => true,
            'sort_order' => 0,
            // Pre-v2 behaviour was "entered by an admin and visible on the site",
            // so that stays the default and every existing test keeps its meaning.
            'status' => Medicine::STATUS_PUBLISHED,
            'source' => Medicine::SOURCE_ADMIN,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => Medicine::STATUS_DRAFT,
            'is_active' => false,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => Medicine::STATUS_PENDING,
            'source' => Medicine::SOURCE_MEMBER,
            'submitted_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => Medicine::STATUS_REJECTED,
            'source' => Medicine::SOURCE_MEMBER,
            'rejected_at' => now(),
            'reject_reason' => 'Missing documentation.',
        ]);
    }

    /** Contributed by a business on the given business source. */
    public function contributedBy(int $businessId, string $source = 'ncda_business_listings'): static
    {
        return $this->state(fn () => [
            'source' => Medicine::SOURCE_MEMBER,
            'created_by_business_id' => $businessId,
            'created_by_business_source' => $source,
        ]);
    }
}
