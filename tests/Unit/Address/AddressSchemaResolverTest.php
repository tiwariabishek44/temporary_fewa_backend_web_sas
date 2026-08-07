<?php

namespace Tests\Unit\Address;

use App\Support\Address\AddressFieldSpec;
use App\Support\Address\AddressSchemaResolver;
use Tests\TestCase;

/**
 * The intl half of the address schema engine (`IntlAddressDriver`).
 *
 * These tests touch NO database — the schema for every non-Nepal country is
 * derived purely from `commerceguys/addressing` metadata. Nepal is the sole
 * exception and is covered by NepalAddressDriverTest.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * REWRITTEN 2026-07-14 because the REQUIREMENT changed, not because the code
 * stopped passing. The previous version of this file asserted the old contract:
 * that Qatar's locality was a free-`text` input, that Germany ordered
 * `postal_code` before `locality`, that the US postal-code rule carried an
 * anchored regex. Every one of those facts is now FALSE BY DESIGN — the address
 * is selects-only, so postal codes and free-text localities are not emitted at
 * all, and there is no `text` type left to assert.
 *
 * Nothing here was weakened to make a red test green. The assertions are
 * strictly STRONGER than what they replace: where the old file checked that a
 * field had the right shape, this one checks that the field does not exist, and
 * adds a sweep asserting NO country anywhere can emit a non-select.
 */
class AddressSchemaResolverTest extends TestCase
{
    /** @return list<string> */
    private function keysFor(string $countryCode): array
    {
        return app(AddressSchemaResolver::class)->for($countryCode)->keys();
    }

    public function test_uae_asks_for_the_country_and_an_emirate_and_nothing_else(): void
    {
        $schema = app(AddressSchemaResolver::class)->for('AE');

        $this->assertSame(['administrative_area'], $schema->keys());

        $emirate = $schema->field('administrative_area');
        $this->assertSame('Emirate', $emirate->label, 'The label is libaddressinput\'s own, not ours.');
        $this->assertSame(AddressFieldSpec::TYPE_SELECT, $emirate->toArray()['type']);
        $this->assertCount(7, $emirate->options, 'The UAE has seven emirates.');
        $this->assertContains('Dubai', array_column($emirate->options, 'label'));
    }

    /**
     * The headline requirement: a country with no subdivision data asks for the
     * COUNTRY ONLY. 195 of the 254 countries in the dataset are in this class.
     */
    public function test_a_country_with_no_subdivision_data_has_no_fields_at_all(): void
    {
        // Verified against the dataset: every one of these is subdivision depth 0.
        foreach (['QA', 'SA', 'KW', 'OM', 'BH', 'GB', 'PT', 'IL', 'DE', 'FR'] as $countryCode) {
            $this->assertSame(
                [],
                $this->keysFor($countryCode),
                "{$countryCode} has no subdivision data, so the picker must ask for the country and stop."
            );
        }
    }

    /**
     * THE INVARIANT. Not one field, of any country, may be anything but a select.
     * Swept across the ENTIRE dataset rather than a hand-picked list, because the
     * one country that regresses this will be the one nobody thought to name.
     */
    public function test_no_country_anywhere_emits_a_text_or_number_field(): void
    {
        $resolver = app(AddressSchemaResolver::class);
        $checked = 0;

        foreach (app(\App\Support\Address\CountryRepository::class)->codes() as $countryCode) {
            foreach ($resolver->for($countryCode)->fields() as $field) {
                $type = $field->toArray()['type'];

                $this->assertSame(
                    AddressFieldSpec::TYPE_SELECT,
                    $type,
                    "{$countryCode}.{$field->key} is a '{$type}' — every address field must be a select."
                );

                $checked++;
            }
        }

        $this->assertGreaterThan(50, $checked, 'Sanity: the sweep must actually have inspected fields.');
    }

    /**
     * Postal codes, street lines and every other free-text column are gone from
     * the schema entirely — the columns survive on `addresses` (dropping them
     * would be a destructive migration on a live table), but nothing offers them.
     */
    public function test_postal_codes_and_address_lines_are_never_emitted(): void
    {
        foreach (['US', 'GB', 'DE', 'JP', 'IN', 'AE', 'QA', 'MY', 'AU', 'KR'] as $countryCode) {
            $keys = $this->keysFor($countryCode);

            foreach (['postal_code', 'address_line1', 'address_line2', 'ward'] as $forbidden) {
                $this->assertNotContains($forbidden, $keys, "{$countryCode} must not offer {$forbidden}.");
            }
        }
    }

    /**
     * ORDER IS THE HIERARCHY, NOT THE POSTAL FORMAT — and Korea is the proof.
     *
     * KR's `getFormat()` string orders the very same three tiers
     * `%dependentLocality | %locality | %administrativeArea` — an envelope runs
     * SMALLEST-first. Sorting by format position (which the driver used to do)
     * therefore rendered Korea's cascade exactly backwards: district before city
     * before province. `getUsedSubdivisionFields()` is hierarchical, so that is
     * what the driver walks.
     */
    public function test_deep_countries_cascade_largest_unit_first_despite_their_postal_format(): void
    {
        // KR and CN are the two depth-3 countries in the dataset.
        foreach (['KR', 'CN'] as $countryCode) {
            $this->assertSame(
                ['administrative_area', 'locality', 'dependent_locality'],
                $this->keysFor($countryCode),
                "{$countryCode} must cascade largest → smallest, not in its postal-format order."
            );
        }
    }

    /**
     * A deeper tier cannot know its options from the country alone, so it declares
     * `dependsOn` and is filled at render time from the parent's answer — the same
     * contract as Nepal's district → local-level cascade.
     */
    public function test_deeper_tiers_declare_their_parent_and_are_filled_on_resolve(): void
    {
        $schema = app(AddressSchemaResolver::class)->for('KR');

        $this->assertNull($schema->field('administrative_area')->dependsOn);
        $this->assertSame('administrative_area', $schema->field('locality')->dependsOn);
        $this->assertSame('locality', $schema->field('dependent_locality')->dependsOn);

        // Unresolved: the top tier is populated, the dependent tiers are not.
        $this->assertNotEmpty($schema->field('administrative_area')->options);
        $this->assertSame([], $schema->field('locality')->options);

        // Resolved against a chosen province, the city tier fills in.
        $seoul = $schema->field('administrative_area')->options[0]['value'];
        $resolved = app(AddressSchemaResolver::class)->resolve('KR', ['administrative_area' => $seoul]);

        $this->assertNotEmpty(
            $resolved->field('locality')->options,
            'Choosing a Korean province must populate its cities.'
        );
    }

    /** Single-tier countries, with the label and option count the library actually ships. */
    public function test_single_tier_countries_expose_exactly_one_select_with_the_librarys_label(): void
    {
        $expected = [
            'IN' => ['State', 36],
            'JP' => ['Prefecture', 47],
            'US' => ['State', 62],
            'AU' => ['State', 8],
            'MY' => ['State', 16],
        ];

        foreach ($expected as $countryCode => [$label, $count]) {
            $schema = app(AddressSchemaResolver::class)->for($countryCode);

            $this->assertSame(['administrative_area'], $schema->keys(), "{$countryCode} has one tier.");
            $this->assertSame($label, $schema->field('administrative_area')->label);
            $this->assertCount($count, $schema->field('administrative_area')->options);
        }
    }

    /**
     * Andorra's ONLY subdivision tier is `locality`, not `administrativeArea`.
     * A driver that assumed "tier 0 == administrative area" would emit nothing for
     * it, or worse, emit a free-text city. Guard the assumption explicitly.
     */
    public function test_a_country_whose_only_tier_is_locality_still_gets_a_select(): void
    {
        $schema = app(AddressSchemaResolver::class)->for('AD');

        $this->assertSame(['locality'], $schema->keys());
        $this->assertNotEmpty($schema->field('locality')->options);
        $this->assertNull($schema->field('locality')->dependsOn);
    }

    public function test_an_unknown_country_asks_for_the_country_only_and_does_not_throw(): void
    {
        // The library falls back to its generic 'ZZ' format, which is depth 0 —
        // so an unknown code correctly yields no fields rather than an exception.
        $this->assertSame([], $this->keysFor('ZZ'));
        $this->assertSame([], $this->keysFor('XX'));
    }

    /**
     * The `addresses` table has no column for a person's name or an organisation —
     * we already know who the member is. libaddressinput lists
     * givenName/familyName/organization among a country's "used fields", so the
     * driver MUST filter them out or the form would ask for the member's name
     * again inside the address block.
     */
    public function test_it_never_emits_person_or_organisation_name_fields(): void
    {
        foreach (['AE', 'JP', 'US', 'GB', 'QA', 'IN', 'KR'] as $countryCode) {
            $keys = $this->keysFor($countryCode);

            foreach (['given_name', 'family_name', 'organization', 'sorting_code', 'address_line3'] as $forbidden) {
                $this->assertNotContains($forbidden, $keys, "{$countryCode} must not expose {$forbidden}.");
            }
        }
    }

    public function test_it_still_derives_required_flags_from_the_country(): void
    {
        $this->assertTrue(
            app(AddressSchemaResolver::class)->for('US')->field('administrative_area')->required,
            'A US state is mandatory per libaddressinput.'
        );
    }
}
