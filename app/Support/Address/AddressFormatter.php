<?php

namespace App\Support\Address;

use App\Models\Address;
use CommerceGuys\Addressing\AddressFormat\AddressField;
use CommerceGuys\Addressing\AddressFormat\AddressFormatRepositoryInterface;
use CommerceGuys\Addressing\Subdivision\SubdivisionRepositoryInterface;

/**
 * An Address → one human-readable line, localised.
 *
 *   Nepal : "Rolpa Municipality, Rolpa, Lumbini, Nepal"
 *   Intl  : "Dubai, United Arab Emirates"
 *
 * This string is not cosmetic. AddressService dual-writes it into the legacy text
 * custom field that Rolpali's live ID-card template reads through
 * `IssueService::resolveCustomField()`, which requires `is_scalar()`. If this
 * returns the wrong thing the card prints the wrong thing; if it returns
 * nothing the card prints blank.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * THE READ PATH IS DELIBERATELY WIDER THAN THE WRITE PATH. Read this before
 * "tidying up" the columns below.
 *
 * As of 2026-07-14 the address FORM is selects-only: no ward, no postal code, no
 * street/address line. Those columns are therefore never WRITTEN again. This class
 * nonetheless keeps READING every one of them, and must:
 *
 *   - Eight `addresses` rows on rolpali-sewa are backfilled from the members' old
 *     free text, which lives in `address_line1` with `province_id = NULL`. They are
 *     real production data and they are what the ID card prints today. A formatter
 *     that only knew about the three Nepal FK tiers would return '' for every one of
 *     them — blanking eight live ID cards to tidy up a column.
 *   - Any address captured BEFORE the change may carry a ward or a postal code.
 *
 * Rendering a column is not the same as offering it. The form's job is to constrain
 * what may be entered; the formatter's job is to lose nothing that already exists.
 */
class AddressFormatter
{
    /**
     * The international columns ordered outermost-in — i.e. most specific first.
     * Used to slot a stored field that the country's own format string does not
     * declare (see `orderedIntlKeys()`).
     */
    private const INTL_CANONICAL_ORDER = [
        'address_line1',
        'address_line2',
        'dependent_locality',
        'locality',
        'administrative_area',
        'postal_code',
    ];

    /** libaddressinput field → our column, for reading the country's format order. */
    private const FIELD_KEYS = [
        AddressField::ADDRESS_LINE1 => 'address_line1',
        AddressField::ADDRESS_LINE2 => 'address_line2',
        AddressField::DEPENDENT_LOCALITY => 'dependent_locality',
        AddressField::LOCALITY => 'locality',
        AddressField::ADMINISTRATIVE_AREA => 'administrative_area',
        AddressField::POSTAL_CODE => 'postal_code',
    ];

    public function __construct(
        private readonly AddressFormatRepositoryInterface $formats,
        private readonly SubdivisionRepositoryInterface $subdivisions,
        private readonly CountryRepository $countries,
    ) {}

    public function format(Address $address): string
    {
        $countryCode = strtoupper(trim((string) $address->country_code));

        $parts = $countryCode === Address::NEPAL
            ? $this->nepalParts($address)
            : $this->intlParts($address, $countryCode);

        if ($countryCode !== '') {
            $parts[] = $this->countries->name($countryCode);
        }

        // An address with nothing but a country is not an address — emit ''
        // rather than a bare "Nepal", which on an ID card reads as a bug.
        if ($this->isEmptyExceptCountry($parts, $countryCode)) {
            return '';
        }

        return implode(', ', $this->clean($parts));
    }

    /**
     * Nepal, inside-out: tole → ward → local level → district → province.
     * Names come from the locale-suffixed generated columns, falling back to
     * `name_en` so a row with no Nepali name still renders under `ne`.
     *
     * @return list<string|null>
     */
    private function nepalParts(Address $address): array
    {
        $localised = function (?object $model): ?string {
            if ($model === null) {
                return null;
            }

            $column = app()->getLocale() === 'ne' ? 'name_ne' : 'name_en';

            return ($model->{$column} ?: $model->name_en) ?: null;
        };

        return [
            $address->address_line1,
            $address->ward !== null
                ? __('address.nepal.ward_number', ['number' => $address->ward])
                : null,
            $localised($address->localLevel),
            $localised($address->district),
            $localised($address->province),
        ];
    }

    /**
     * International, in the order the country itself writes an address — so
     * Germany renders "Torstrasse 1, 10119, Berlin" and the USA renders
     * "1600 Amphitheatre Parkway, Mountain View, California, 94043".
     *
     * @return list<string|null>
     */
    private function intlParts(Address $address, string $countryCode): array
    {
        $parts = [];

        foreach ($this->orderedIntlKeys($address, $countryCode) as $key) {
            $value = $address->{$key};

            if ($value === null || trim((string) $value) === '') {
                continue;
            }

            $parts[] = $key === 'administrative_area'
                ? $this->subdivisionName($countryCode, (string) $value)
                : (string) $value;
        }

        return $parts;
    }

    /**
     * The stored columns, ordered by the country's format string.
     *
     * A country's format may omit a field we nonetheless hold a value for — the
     * UAE's format has no `%locality`, yet a member may have "Al Barsha" stored
     * (from a backfill, or from a country switch after saving). Dropping it
     * would silently lose data the member typed, so any stored-but-undeclared
     * field is slotted back in at its canonical outermost-in position.
     *
     * @return list<string>
     */
    private function orderedIntlKeys(Address $address, string $countryCode): array
    {
        // A blank country_code is bad data, but it must not throw:
        // AddressFormatRepository::get('') raises "Missing required property
        // country_code", and an exception here would take down the ID card that
        // reads this string. Fall back to the canonical order.
        if ($countryCode === '') {
            return self::INTL_CANONICAL_ORDER;
        }

        $format = $this->formats->get($countryCode);
        $formatString = $format->getFormat();

        $positions = [];

        foreach ($format->getUsedFields() as $field) {
            if (! isset(self::FIELD_KEYS[$field])) {
                continue;
            }

            $position = strpos($formatString, '%'.$field);

            if ($position !== false) {
                $positions[self::FIELD_KEYS[$field]] = $position;
            }
        }

        asort($positions);

        $ordered = array_keys($positions);

        foreach (self::INTL_CANONICAL_ORDER as $canonicalIndex => $key) {
            if (isset($positions[$key])) {
                continue;   // the country declares it — already placed
            }

            $value = $address->{$key} ?? null;

            if ($value === null || trim((string) $value) === '') {
                continue;   // nothing stored — nothing to rescue
            }

            $ordered = $this->insertAtCanonicalSlot($ordered, $key, $canonicalIndex);
        }

        return $ordered;
    }

    /**
     * Insert an undeclared key immediately before the first already-placed key
     * that sits further out than it does.
     *
     * @param  list<string>  $ordered
     * @return list<string>
     */
    private function insertAtCanonicalSlot(array $ordered, string $key, int $canonicalIndex): array
    {
        foreach ($ordered as $position => $placed) {
            $placedIndex = array_search($placed, self::INTL_CANONICAL_ORDER, true);

            if ($placedIndex !== false && $placedIndex > $canonicalIndex) {
                array_splice($ordered, $position, 0, [$key]);

                return $ordered;
            }
        }

        $ordered[] = $key;

        return $ordered;
    }

    /**
     * "DU" → "Dubai". The select stores libaddressinput's subdivision code, and
     * an ID card must never print the code. A value that is not a known code
     * (free text, or a country with no subdivision data) passes straight
     * through.
     */
    private function subdivisionName(string $countryCode, string $value): string
    {
        $list = $this->subdivisions->getList([$countryCode], app()->getLocale());

        return (string) ($list[$value] ?? $value);
    }

    /** @param  list<string|null>  $parts */
    private function isEmptyExceptCountry(array $parts, string $countryCode): bool
    {
        $withoutCountry = $countryCode === '' ? $parts : array_slice($parts, 0, -1);

        return $this->clean($withoutCountry) === [];
    }

    /**
     * @param  list<string|null>  $parts
     * @return list<string>
     */
    private function clean(array $parts): array
    {
        $clean = [];

        foreach ($parts as $part) {
            $part = trim((string) $part);

            if ($part !== '') {
                $clean[] = $part;
            }
        }

        return $clean;
    }
}
