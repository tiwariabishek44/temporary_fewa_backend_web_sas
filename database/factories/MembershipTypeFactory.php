<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\MembershipType>
 */
class MembershipTypeFactory extends Factory
{
    /**
     * membership_types.code_numeric is UNIQUE, and `fake()->unique()` does NOT make it
     * so: that call constructs a FRESH UniqueGenerator every time, whose "already used"
     * memory starts empty — so it degrades to a plain random draw from 90 values against
     * a unique index. Any test creating two membership types had a ~1-in-90 chance of a
     * 1062 duplicate-key error, which duly fired at random across a full suite run and
     * read as a failure in whichever test drew the short straw.
     *
     * A process-wide counter is deterministic and actually unique. Each test truncates
     * the table, so wrapping the 2-char space is harmless — it only has to stay unique
     * WITHIN a test.
     */
    private static int $codeSequence = 0;

    public function definition(): array
    {
        $code = 10 + (self::$codeSequence++ % 90);

        return [
            'code_numeric' => str_pad((string) $code, 2, '0', STR_PAD_LEFT),
            'name_en' => fake()->unique()->word(),
            'name_ne' => null,
            'default_renewal_charge' => fake()->numberBetween(1000, 5000),
            'order_index' => fake()->numberBetween(1, 100),
            'description_en' => fake()->sentence(),
            'description_ne' => null,
            'is_active' => true,
            'is_lifetime' => false,
        ];
    }
}
