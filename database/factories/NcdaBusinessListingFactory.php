<?php

namespace Database\Factories;

use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessListing;
use App\Models\Province;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NcdaBusinessListing>
 */
class NcdaBusinessListingFactory extends Factory
{
    protected $model = NcdaBusinessListing::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company();

        return [
            'user_id' => User::factory(),
            'business_name' => $name,
            // Slug must be unique per row; suffix with a short random token so
            // bulk factory calls in a single test don't collide on the unique
            // index. Tests that exercise SlugGenerator should not use this
            // factory's slug — they should run service methods that re-slug.
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'phone_primary' => '+977'.$this->faker->numerify('##########'),
            // Locations are reference data — no factories. Tests must seed
            // a province/district/local_level row before invoking the
            // factory; we look it up rather than creating one to avoid
            // proliferation of duplicate rows across many factory calls.
            'province_id' => fn () => Province::query()->value('id'),
            'district_id' => fn (array $attrs) => District::query()
                ->where('province_id', $attrs['province_id'])
                ->value('id'),
            'local_level_id' => fn (array $attrs) => LocalLevel::query()
                ->where('district_id', $attrs['district_id'])
                ->value('id'),
            'gps_lat' => null,
            'gps_lng' => null,
            'status' => NcdaBusinessListing::STATUS_ACTIVE,
            'submitted_at' => now(),
            'approved_at' => now(),
        ];
    }

    public function pending(): self
    {
        return $this->state([
            'status' => NcdaBusinessListing::STATUS_PENDING,
            'submitted_at' => now(),
            'approved_at' => null,
        ]);
    }

    public function rejected(): self
    {
        return $this->state([
            'status' => NcdaBusinessListing::STATUS_REJECTED,
            'submitted_at' => now()->subDay(),
            'approved_at' => null,
            'rejected_at' => now(),
            'reject_reason' => 'Test reason',
        ]);
    }

    public function withGps(float $lat = 27.7172, float $lng = 85.3240): self
    {
        return $this->state([
            'gps_lat' => $lat,
            'gps_lng' => $lng,
        ]);
    }
}
