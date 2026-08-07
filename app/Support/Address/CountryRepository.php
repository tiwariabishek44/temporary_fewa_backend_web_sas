<?php

namespace App\Support\Address;

use CommerceGuys\Addressing\Country\CountryRepositoryInterface;

/**
 * The country list behind the address picker's first field.
 *
 * There is no `countries` table in this codebase and this class deliberately
 * does not add one: libaddressinput already ships the ISO-3166 list localised
 * into both of our locales (en + ne), and it is the same dataset the address
 * schema itself is derived from — one source of truth, no drift.
 */
final class CountryRepository
{
    public function __construct(
        private readonly CountryRepositoryInterface $countries,
    ) {}

    /**
     * Every country, sorted by its localised name.
     *
     * @return list<array{code: string, name: string, name_en: string, name_ne: string}>
     */
    public function all(?string $locale = null): array
    {
        $locale = $locale ?? app()->getLocale();

        $localised = $this->countries->getList($locale);
        $english = $this->countries->getList('en');
        $nepali = $this->countries->getList('ne');

        $countries = [];

        foreach ($localised as $code => $name) {
            $countries[] = [
                'code' => (string) $code,
                'name' => (string) $name,
                'name_en' => (string) ($english[$code] ?? $name),
                'name_ne' => (string) ($nepali[$code] ?? $name),
            ];
        }

        usort($countries, static fn (array $a, array $b): int => strcoll($a['name'], $b['name']));

        return $countries;
    }

    /**
     * Picker-ready options, in the same {value,label} shape as every other
     * `select` in an AddressSchema.
     *
     * `$pinned` floats those countries to the top, in alphabetical order among
     * themselves, leaving the remainder alphabetical below them. A pinned country is
     * MOVED, never copied — it appears exactly once, or the member scrolls to where
     * they expect it, finds it there, and picks from a list that no longer matches
     * the one anybody else was shown.
     *
     * WHICH countries those are is emphatically NOT this class's business, and there
     * is deliberately no default: ~200 alphabetical countries buries the one that
     * ~99% of a given tenant's members live in, but the cure for that is the TENANT'S
     * configured default country (membership.address.<kind>.default_country), handed
     * in by the caller. Name a country here and you have shipped one client's identity
     * into shared code that all 28 tenants inherit — the same bug, one layer down.
     *
     * Unknown or malformed codes are dropped rather than invented into options: the
     * pin comes from a tenant-editable setting, and an `<option value="ZZZ">` would be
     * rejected by the picker's own `Rule::in(codes())` with no way for the member out.
     *
     * @param  list<string>  $pinned  Country codes to float to the top, most-preferred first.
     * @return list<array{value: string, label: string}>
     */
    public function options(?string $locale = null, array $pinned = []): array
    {
        $options = array_map(
            static fn (array $c): array => ['value' => $c['code'], 'label' => $c['name']],
            $this->all($locale)
        );

        $pinned = array_filter(array_map(
            static fn (mixed $code): string => is_string($code) ? strtoupper(trim($code)) : '',
            $pinned,
        ));

        if ($pinned === []) {
            return $options;
        }

        $top = [];
        $rest = [];

        // $options is already sorted, so partitioning it preserves the alphabetical
        // order in BOTH groups without a second sort — and the caller's ordering of
        // $pinned is intentionally not honoured beyond membership.
        foreach ($options as $option) {
            if (in_array($option['value'], $pinned, true)) {
                $top[] = $option;
            } else {
                $rest[] = $option;
            }
        }

        return [...$top, ...$rest];
    }

    /**
     * The localised country name. Falls back to the raw code for an
     * unrecognised one so a formatter can never blow up on bad data.
     */
    public function name(string $countryCode, ?string $locale = null): string
    {
        $countryCode = strtoupper($countryCode);

        return $this->countries->getList($locale ?? app()->getLocale())[$countryCode]
            ?? $this->countries->getList('en')[$countryCode]
            ?? $countryCode;
    }

    public function exists(string $countryCode): bool
    {
        return isset($this->countries->getList('en')[strtoupper($countryCode)]);
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_map('strval', array_keys($this->countries->getList('en')));
    }
}
