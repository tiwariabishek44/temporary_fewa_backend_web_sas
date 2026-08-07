<?php

namespace Tests\Unit\Medicines;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The lossless-migration contract, pinned.
 *
 * `2026_07_14_150400_migrate_medicine_forms_and_pack_sizes_to_units` folds the
 * retired `pack_sizes` table into `units` + `medicine_prices.qty`. The mapping
 * from a free-text label ("5ml", "10x10", "Strip of 10") to a (qty, unit) pair
 * is the ONLY lossy-risk logic in the whole migration — every other step is a
 * 1:1 row copy.
 *
 * A migration runs once and then its behaviour is unobservable, so this test
 * reaches into it by reflection rather than letting the rules rot untested.
 * The end-to-end losslessness (every legacy row lands in `units` or in a
 * `medicine_prices.qty`, orphans archived to `medicine_catalog_audit_logs`) is
 * verified against a real pre-v2 -> v2 upgrade; this file pins the rules that
 * upgrade depends on.
 */
class PackSizeToUnitQtyParserTest extends TestCase
{
    private function parse(string $label): array
    {
        $migration = require dirname(__DIR__, 3)
            .'/database/migrations/tenant/2026_07_14_150400_migrate_medicine_forms_and_pack_sizes_to_units.php';

        $method = new ReflectionMethod($migration, 'parsePackLabel');
        $method->setAccessible(true);

        return $method->invoke($migration, $label);
    }

    /** "5ml" -> 5 of a "ml" unit. Both halves survive. */
    public function test_a_number_glued_to_a_unit_splits_into_both(): void
    {
        $this->assertSame(['qty' => 5, 'unit' => 'ml'], $this->parse('5ml'));
    }

    /**
     * "10x10" = 10 strips of 10 tablets = 100 base units. Digit runs multiply,
     * and the "x" is glue, not a unit.
     */
    public function test_digit_runs_multiply_into_a_single_base_quantity(): void
    {
        $this->assertSame(['qty' => 100, 'unit' => null], $this->parse('10x10'));
    }

    public function test_glue_words_are_not_mistaken_for_units(): void
    {
        $this->assertSame(['qty' => 10, 'unit' => 'Strip'], $this->parse('Strip of 10'));
    }

    /**
     * "100ml Bottle": both "ml" and "Bottle" are canonical units. The LAST match
     * wins, because the pack unit ("Bottle") is what a price is quoted per —
     * not the volume it happens to contain.
     */
    public function test_the_last_canonical_unit_wins_when_a_label_names_two(): void
    {
        $this->assertSame(['qty' => 100, 'unit' => 'Bottle'], $this->parse('100ml Bottle'));
    }

    /** A bare number is a quantity with no unit — it lands in `qty` alone. */
    public function test_a_bare_number_yields_a_quantity_and_no_unit(): void
    {
        $this->assertSame(['qty' => 1, 'unit' => null], $this->parse('1'));
        $this->assertSame(['qty' => 7, 'unit' => null], $this->parse('7'));
    }

    /** Canonical matching is case-insensitive, but the canonical spelling is kept. */
    public function test_canonical_units_match_case_insensitively_and_normalise(): void
    {
        $this->assertSame(['qty' => 20, 'unit' => 'Capsule'], $this->parse('20 CAPSULE'));
        $this->assertSame(['qty' => 6, 'unit' => 'Sachet'], $this->parse('6 sachet'));
    }

    /**
     * A non-canonical word is still preserved as a unit name rather than dropped.
     * Losing an admin's "Blister" because it is not in our seed list would be
     * exactly the data loss this migration is not allowed to cause.
     */
    public function test_an_unknown_word_is_preserved_as_a_unit_rather_than_dropped(): void
    {
        $this->assertSame(['qty' => 15, 'unit' => 'Blister'], $this->parse('Blister 15'));
    }

    /** A label with no digits at all is a pure unit. */
    public function test_a_label_with_no_digits_is_a_pure_unit(): void
    {
        $this->assertSame(['qty' => null, 'unit' => 'Vial'], $this->parse('Vial'));
    }

    /** Whitespace must not change the outcome. */
    public function test_surrounding_whitespace_is_ignored(): void
    {
        $this->assertSame(['qty' => 5, 'unit' => 'ml'], $this->parse('  5ml  '));
    }
}
