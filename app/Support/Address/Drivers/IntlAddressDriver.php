<?php

namespace App\Support\Address\Drivers;

use App\Support\Address\AddressFieldSpec;
use App\Support\Address\AddressSchema;
use App\Support\Address\CountryRepository;
use CommerceGuys\Addressing\AddressFormat\AddressField;
use CommerceGuys\Addressing\AddressFormat\AddressFormat;
use CommerceGuys\Addressing\AddressFormat\AddressFormatRepositoryInterface;
use CommerceGuys\Addressing\Subdivision\SubdivisionRepositoryInterface;

/**
 * Every country except Nepal, driven by `commerceguys/addressing` (Google's
 * libaddressinput dataset).
 *
 * REWRITTEN 2026-07-14, by owner instruction. The driver now emits **nothing but
 * the country's SUBDIVISION tiers**, each one a `<select>`, ordered largest
 * administrative unit → smallest. Concretely:
 *
 *   AE (depth 1) → Emirate                                    (7 options)
 *   US (depth 1) → State                                      (62 options)
 *   AD (depth 1) → City          — AD's ONLY tier is `locality`, not
 *                                  `administrativeArea`; never assume otherwise
 *   KR (depth 3) → Do/Si → City → District                    (17 top options)
 *   QA (depth 0) → nothing at all — the picker asks for the country and stops
 *
 * WHAT IS GONE, AND WHY. Postal code, address line 1/2, and any `locality` /
 * `dependentLocality` a country names WITHOUT having subdivision data for it,
 * were all free-text inputs. An address is a walk down an administrative
 * hierarchy; a value we cannot OFFER cannot be TRUSTED, so a field we cannot
 * offer as a select does not exist. 195 of the 254 countries in the dataset have
 * subdivision depth 0 — for every one of them this driver now returns an EMPTY
 * field list, which is the correct and honest answer, not a degenerate one.
 *
 * ORDER COMES FROM THE HIERARCHY, NOT THE POSTAL FORMAT. This is the subtle one.
 * `getFormat()` writes an envelope, and an envelope runs SMALLEST-first: Korea's
 * and China's format strings order the very same three tiers
 * `dependentLocality > locality > administrativeArea` — exactly backwards from
 * the top-to-bottom cascade a form must present. `getUsedSubdivisionFields()`
 * returns them in true hierarchical order, so that is what we walk. The old
 * format-position sort (correct for a postal LABEL, wrong for a FORM) is gone.
 *
 * Nepal deliberately does NOT come through here: libaddressinput ships no NP
 * subdivision data at all (NP is depth 0), so this driver would return zero
 * fields for it. Nepal's richness lives in our own tables. See NepalAddressDriver.
 */
final class IntlAddressDriver
{
    /**
     * The three subdivision tiers libaddressinput can express → our `addresses`
     * column. NOTHING ELSE IS EMITTED: no postal code, no address lines, no
     * recipient name or organisation (libaddressinput lists those because it
     * models a full postal label — we already know who the member is).
     *
     * A country uses a PREFIX of this list, of length `getSubdivisionDepth()`.
     * The map is deliberately keyed in hierarchy order so `array_slice` alone
     * yields largest → smallest.
     */
    private const FIELD_KEYS = [
        AddressField::ADMINISTRATIVE_AREA => 'administrative_area',
        AddressField::LOCALITY => 'locality',
        AddressField::DEPENDENT_LOCALITY => 'dependent_locality',
    ];

    /** Max length of every subdivision-code column (`$t->string(...)` = VARCHAR(255)). */
    private const TEXT_MAX = 255;

    public function __construct(
        private readonly AddressFormatRepositoryInterface $formats,
        private readonly SubdivisionRepositoryInterface $subdivisions,
        private readonly CountryRepository $countries,
    ) {}

    public function schema(string $countryCode): AddressSchema
    {
        $countryCode = strtoupper($countryCode);

        // AddressFormatRepository::get() never throws: an unrecognised code
        // falls back to the generic 'ZZ' definition, which is depth 0 — so an
        // unknown country asks for the country and nothing else. Correct.
        $format = $this->formats->get($countryCode);

        $required = $format->getRequiredFields();
        $tiers = $this->subdivisionTiers($format);
        $specs = [];

        foreach ($tiers as $depth => $field) {
            $key = self::FIELD_KEYS[$field] ?? null;

            if ($key === null) {
                break;      // a tier we have no column for; everything under it is unreachable
            }

            if ($depth === 0) {
                // The top tier's options depend only on the country, so resolve now.
                $options = $this->subdivisionOptions([$countryCode]);

                if ($options === []) {
                    // The country DECLARES a subdivision tier but ships no data for
                    // it. A select with no options is not a control — and a text
                    // fallback is precisely what we are no longer allowed to emit.
                    // Drop this tier and every tier beneath it.
                    break;
                }

                $dependsOn = null;
            } else {
                // A deeper tier is narrowed by its parent's value, which we do not
                // know at schema time. Declare the dependency and let the resolver
                // fill the options in — the same contract as Nepal's
                // district → local-level cascade.
                $options = [];
                $dependsOn = self::FIELD_KEYS[$tiers[$depth - 1]];
            }

            $specs[] = new AddressFieldSpec(
                key: $key,
                label: $this->label($field, $format),
                required: in_array($field, $required, true),
                options: $options,
                dependsOn: $dependsOn,
                rules: ['string', 'max:'.self::TEXT_MAX],
            );
        }

        return new AddressSchema($countryCode, $specs, $this->countries->name($countryCode));
    }

    /**
     * Options for a subdivision tier, given its resolved parent chain
     * (`[$countryCode]`, or `[$countryCode, $parentSubdivisionCode]` deeper in).
     * Public so the resolver can fill a dependent tier once the parent is known.
     *
     * @param  list<string>  $parents
     * @return list<array{value: string, label: string}>
     */
    public function subdivisionOptions(array $parents): array
    {
        $list = $this->subdivisions->getList($parents, app()->getLocale());

        $options = [];

        foreach ($list as $code => $name) {
            $options[] = ['value' => (string) $code, 'label' => (string) $name];
        }

        return $options;
    }

    /**
     * The country's REAL subdivision tiers, largest first.
     *
     * `getUsedSubdivisionFields()` always names all three candidate tiers;
     * `getSubdivisionDepth()` says how many of them the dataset actually carries.
     * Qatar, for instance, names `locality` as a subdivision field but has depth
     * 0 — so Qatar has no tiers, and therefore no address fields whatsoever.
     *
     * @return list<string>
     */
    private function subdivisionTiers(AddressFormat $format): array
    {
        return array_slice($format->getUsedSubdivisionFields(), 0, $format->getSubdivisionDepth());
    }

    /** The human label for a tier, per the country's own declared type. */
    private function label(string $field, AddressFormat $format): string
    {
        [$typeKey, $group] = match ($field) {
            AddressField::ADMINISTRATIVE_AREA => [$format->getAdministrativeAreaType(), 'administrative_area_types'],
            AddressField::LOCALITY => [$format->getLocalityType(), 'locality_types'],
            AddressField::DEPENDENT_LOCALITY => [$format->getDependentLocalityType(), 'dependent_locality_types'],
            default => [null, null],
        };

        if ($typeKey !== null && $group !== null) {
            $line = "address.{$group}.{$typeKey}";

            if (__($line) !== $line) {
                return __($line);
            }

            // libaddressinput added a type key we have not translated yet — degrade
            // to a readable label rather than throwing at a member mid-form.
            return ucwords(str_replace('_', ' ', $typeKey));
        }

        return __('address.fields.'.self::FIELD_KEYS[$field]);
    }
}
