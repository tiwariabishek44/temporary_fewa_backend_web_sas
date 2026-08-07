<?php

namespace Tests\Unit\Address;

use App\Support\Address\CountryRepository;
use Tests\TestCase;

/**
 * The country list, and the ONE thing that is allowed to reorder it: a caller's
 * pinned codes.
 *
 * ~200 alphabetical countries buries the one that ~99% of a given tenant's members
 * actually live in. The fix is NOT to name that country here — this file must stay
 * greppably free of 'NP', exactly as CountryRepository, WithAddressCapture and the
 * picker partial are free of it. The repository is handed the codes to float; WHICH
 * codes those are is the TENANT'S configuration (membership.address.<kind>.default_country),
 * so a tenant in Qatar fixes their own list by editing a setting, not by waiting for
 * a release. Hardcode a country here and you have shipped the first client's identity
 * into shared code that all 28 tenants inherit.
 */
class CountryRepositoryTest extends TestCase
{
    private function repo(): CountryRepository
    {
        return app(CountryRepository::class);
    }

    /**
     * @param  list<array{value: string, label: string}>  $options
     * @return list<string>
     */
    private function codes(array $options): array
    {
        return array_column($options, 'value');
    }

    /**
     * THE NO-REGRESSION TEST. Every tenant that has not configured a default country
     * gets byte-identical output to what shipped — same list, same order. This is the
     * one that proves the other 27 tenants cannot be dragged into the change.
     */
    public function test_pinning_nothing_leaves_the_list_exactly_as_it_was(): void
    {
        $baseline = $this->repo()->options('en');

        $this->assertSame($baseline, $this->repo()->options('en', []));
        $this->assertGreaterThan(150, count($baseline), 'Sanity: this should be the full ISO-3166 list.');

        // …and "as it was" means alphabetical by localised name.
        $labels = array_column($baseline, 'label');
        $sorted = $labels;
        usort($sorted, static fn (string $a, string $b): int => strcoll($a, $b));

        $this->assertSame($sorted, $labels);
    }

    public function test_a_pinned_country_is_first(): void
    {
        $options = $this->repo()->options('en', ['NP']);

        $this->assertSame('NP', $options[0]['value']);
        $this->assertSame('Nepal', $options[0]['label']);
    }

    /**
     * Floating a country to the top must MOVE it, not COPY it. A duplicate is not a
     * cosmetic wart: the member scrolls to where they expect it, finds it, and the
     * list they were shown no longer matches the list the next tenant sees.
     */
    public function test_a_pinned_country_appears_exactly_once(): void
    {
        $codes = $this->codes($this->repo()->options('en', ['NP']));

        $this->assertSame(1, count(array_keys($codes, 'NP', true)));
        $this->assertSame(count($this->repo()->options('en')), count($codes), 'Pinning must not add or drop a country.');
    }

    /** Everything below the pin is the same list, in the same alphabetical order. */
    public function test_the_unpinned_remainder_stays_alphabetical(): void
    {
        $baseline = $this->codes($this->repo()->options('en'));
        $pinned = $this->codes($this->repo()->options('en', ['NP']));

        $this->assertSame(
            array_values(array_diff($baseline, ['NP'])),
            array_slice($pinned, 1),
        );
    }

    /** Several pins: the group floats, and WITHIN the group it is still alphabetical. */
    public function test_multiple_pins_float_together_and_stay_alphabetical_among_themselves(): void
    {
        // Deliberately handed in NON-alphabetical order: the repository sorts, the caller does not have to.
        $options = $this->repo()->options('en', ['QA', 'AE', 'NP']);

        $this->assertSame(['NP', 'QA', 'AE'], array_slice($this->codes($options), 0, 3));
        $this->assertSame(['Nepal', 'Qatar', 'United Arab Emirates'], array_column(array_slice($options, 0, 3), 'label'));
    }

    /**
     * The pin is a tenant-editable SETTING, i.e. attacker-adjacent free text. A code
     * that is not a country must be dropped, never invented into an option — an
     * `<option value="ZZZ">` would sail through `Rule::in(codes())`… no, it would
     * fail it, and the member would be told their country is invalid with no way out.
     */
    public function test_an_unknown_pinned_code_is_ignored(): void
    {
        $baseline = $this->repo()->options('en');
        $options = $this->repo()->options('en', ['ZZZ', '', 'NP']);

        $this->assertSame('NP', $options[0]['value']);
        $this->assertSame(count($baseline), count($options));
        $this->assertNotContains('ZZZ', $this->codes($options));
    }

    /** AddressConfig upper-cases, but the repository must not depend on it having done so. */
    public function test_a_pinned_code_is_matched_case_insensitively(): void
    {
        $this->assertSame('NP', $this->repo()->options('en', ['np'])[0]['value']);
        $this->assertSame('NP', $this->repo()->options('en', [' Np '])[0]['value']);
    }

    /**
     * The bug was REPORTED on the Nepali site, where the label is नेपाल and the
     * alphabetical order is a different one entirely. Pinning is by CODE, so the
     * locale cannot affect which country floats — only what it is called.
     */
    public function test_pinning_is_by_code_so_it_survives_the_locale(): void
    {
        $options = $this->repo()->options('ne', ['NP']);

        $this->assertSame('NP', $options[0]['value']);
        $this->assertSame('नेपाल', $options[0]['label']);
        $this->assertSame(1, count(array_keys($this->codes($options), 'NP', true)));
    }
}
