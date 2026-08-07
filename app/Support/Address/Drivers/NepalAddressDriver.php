<?php

namespace App\Support\Address\Drivers;

use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Support\Address\AddressFieldSpec;
use App\Support\Address\AddressSchema;
use App\Support\Address\CountryRepository;

/**
 * Nepal — the one country that cannot come from libaddressinput.
 *
 * The library ships **no `NP` subdivision data whatsoever** (there is no
 * NP.json in its resources/subdivision/), and its Nepal address format is only
 * `addressLine1 / addressLine2 / locality postalCode` — no province, no
 * district. Everything below therefore reads our own
 * `provinces` → `districts` → `local_levels` tables.
 *
 * Emits exactly these keys, largest administrative unit first, all selects:
 *
 *   province_id → district_id → local_level_id
 *
 * REMOVED 2026-07-14, by owner instruction: `ward` (a number the member typed,
 * or a select of 1..N that depended on a `ward_count` we have never seeded) and
 * `address_line1` ("Tole / Street", free text). Both were the only NON-select
 * fields Nepal had. The columns survive on `addresses` — dropping them would be
 * a destructive migration on a live table carrying eight backfilled production
 * rows whose free text sits in `address_line1` — but nothing writes or validates
 * them any more. `local_levels.ward_count` is likewise dead. AddressFormatter
 * still READS `address_line1` and `ward`, deliberately, so those existing rows
 * keep rendering on the ID card; see the note there.
 *
 * Only `province_id` carries its options up front. `district_id` and
 * `local_level_id` declare `dependsOn` and are filled at render time from the
 * parent's selected value — loading all 753 local levels into every form would
 * be absurd, and the same contract is what the intl driver uses for a
 * multi-tier country.
 */
final class NepalAddressDriver
{
    public const COUNTRY_CODE = 'NP';

    public function __construct(
        private readonly CountryRepository $countries,
    ) {}

    public function schema(): AddressSchema
    {
        $fields = [
            new AddressFieldSpec(
                key: 'province_id',
                label: __('address.nepal.province'),
                required: true,
                options: $this->provinceOptions(),
                rules: ['integer', 'exists:provinces,id'],
            ),

            new AddressFieldSpec(
                key: 'district_id',
                label: __('address.nepal.district'),
                required: true,
                options: [],
                dependsOn: 'province_id',
                rules: ['integer', 'exists:districts,id'],
            ),

            new AddressFieldSpec(
                key: 'local_level_id',
                label: __('address.nepal.local_level'),
                required: true,
                options: [],
                dependsOn: 'district_id',
                rules: ['integer', 'exists:local_levels,id'],
            ),
        ];

        return new AddressSchema(
            self::COUNTRY_CODE,
            $fields,
            $this->countries->name(self::COUNTRY_CODE),
        );
    }

    /** @return list<array{value: int, label: string}> */
    public function provinceOptions(): array
    {
        return $this->options(Province::query()->where('is_active', true));
    }

    /** @return list<array{value: int, label: string}> */
    public function districtOptions(?int $provinceId): array
    {
        if ($provinceId === null) {
            return [];
        }

        return $this->options(
            District::query()->where('is_active', true)->where('province_id', $provinceId)
        );
    }

    /** @return list<array{value: int, label: string}> */
    public function localLevelOptions(?int $districtId): array
    {
        if ($districtId === null) {
            return [];
        }

        return $this->options(
            LocalLevel::query()->where('is_active', true)->where('district_id', $districtId)
        );
    }

    /**
     * Shared option builder for the three geo tiers.
     *
     * Ordering and labelling both run off the locale-suffixed generated column
     * (`name_en` / `name_ne`), falling back to `name_en` when the current locale
     * has no translation for a row — a district with no Nepali name must still
     * appear in the list rather than render as an empty option.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<*>  $query
     * @return list<array{value: int, label: string}>
     */
    private function options($query): array
    {
        $column = app()->getLocale() === 'ne' ? 'name_ne' : 'name_en';

        return $query
            ->orderBy($column)
            ->get(['id', 'name_en', 'name_ne'])
            ->map(fn ($row): array => [
                'value' => (int) $row->id,
                'label' => (string) ($row->{$column} ?: $row->name_en),
            ])
            ->all();
    }
}
