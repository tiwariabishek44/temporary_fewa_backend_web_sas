<?php

namespace App\Support\Address;

use App\Support\Address\Drivers\IntlAddressDriver;
use App\Support\Address\Drivers\NepalAddressDriver;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\Cache;

/**
 * The one entry point into the address engine: a country code in, an ordered
 * list of field specs out. Everything downstream — the Blade picker, the
 * validator, the formatter, and (Phase 2) the address-schema API endpoint —
 * reads that list and nothing else, so no consumer contains country-specific
 * logic.
 *
 *     AddressSchemaResolver::for('NP')  →  NepalAddressDriver   (our own tables)
 *     AddressSchemaResolver::for('AE')  →  IntlAddressDriver    (libaddressinput)
 */
class AddressSchemaResolver
{
    public const NEPAL = 'NP';

    /** @var array<string, AddressSchema> Per-request memo, keyed by "CC:locale". */
    private array $memo = [];

    public function __construct(
        private readonly IntlAddressDriver $intl,
        private readonly NepalAddressDriver $nepal,
    ) {}

    public function for(string $countryCode): AddressSchema
    {
        $countryCode = strtoupper(trim($countryCode));
        $locale = app()->getLocale();
        $memoKey = $countryCode.':'.$locale;

        if (isset($this->memo[$memoKey])) {
            return $this->memo[$memoKey];
        }

        // Nepal is DB-backed (provinces / districts / local_levels), so it is
        // memoised for the request but deliberately NOT written to the shared
        // cache: an admin deactivating a province must take effect on the next
        // request, not after a cache flush nobody remembers to run.
        if ($countryCode === self::NEPAL) {
            return $this->memo[$memoKey] = $this->nepal->schema();
        }

        // Everything else is pure libaddressinput data — no DB, immutable for the
        // life of the installed package version, so it is safe to cache forever.
        // The cache key carries the package version: a `composer update` that
        // ships new metadata invalidates every entry instead of serving stale
        // labels.
        $schema = Cache::rememberForever(
            "address.schema.{$this->datasetVersion()}.{$countryCode}.{$locale}",
            fn (): AddressSchema => $this->intl->schema($countryCode),
        );

        return $this->memo[$memoKey] = $schema;
    }

    /**
     * The country's schema with every DEPENDENT tier resolved against the answers
     * chosen so far.
     *
     * `for()` cannot do this and must not try: it is cached, while a dependent
     * tier is a function of its parent's value and changes on every keystroke.
     * What is filled in here is OPTIONS: the districts of the chosen province,
     * the sub-areas of the chosen Korean province. Loading all 753 local levels
     * into every form (or every country's every subdivision) would be absurd, so
     * `for()` leaves them empty and declares `dependsOn` instead.
     *
     * This is the single dispatch point for "which driver owns this country" that
     * every RENDERING and VALIDATING consumer goes through — the Livewire picker
     * today, the address-schema API endpoint in Phase 2. `for()` remains the
     * shape-only entry point.
     *
     * @param  array<string, mixed>  $values  field key => answer, as held by the form
     */
    public function resolve(string $countryCode, array $values = []): AddressSchema
    {
        $countryCode = strtoupper(trim($countryCode));
        $schema = $this->for($countryCode);

        return $countryCode === self::NEPAL
            ? $this->resolveNepal($schema, $values)
            : $this->resolveIntl($schema, $values);
    }

    /** @param  array<string, mixed>  $values */
    private function resolveNepal(AddressSchema $schema, array $values): AddressSchema
    {
        $provinceId = $this->id($values['province_id'] ?? null);
        $districtId = $this->id($values['district_id'] ?? null);

        $fields = array_map(fn (AddressFieldSpec $field): AddressFieldSpec => match ($field->key) {
            'district_id' => $field->withOptions($this->nepal->districtOptions($provinceId)),
            'local_level_id' => $field->withOptions($this->nepal->localLevelOptions($districtId)),
            default => $field,
        }, $schema->fields());

        return new AddressSchema($schema->countryCode(), $fields, $schema->countryName());
    }

    /** @param  array<string, mixed>  $values */
    private function resolveIntl(AddressSchema $schema, array $values): AddressSchema
    {
        $fields = [];

        foreach ($schema->fields() as $field) {
            if ($field->dependsOn === null) {
                $fields[] = $field;   // top tier — its options came off the country alone

                continue;
            }

            $parents = $this->parentChain($schema, $field, $values);

            $fields[] = $field->withOptions(
                $parents === null ? [] : $this->intl->subdivisionOptions($parents)
            );
        }

        return new AddressSchema($schema->countryCode(), $fields, $schema->countryName());
    }

    /**
     * The `[country, …ancestor codes]` chain libaddressinput needs to look a
     * subdivision tier up, walked from the field back to the country. Returns null
     * when ANY ancestor is unanswered — a tier whose parent is blank has no options
     * yet, and asking for them with a hole in the chain would silently return the
     * wrong list.
     *
     * @param  array<string, mixed>  $values
     * @return list<string>|null
     */
    private function parentChain(AddressSchema $schema, AddressFieldSpec $field, array $values): ?array
    {
        $chain = [];
        $cursor = $field->dependsOn;

        while ($cursor !== null) {
            $value = $values[$cursor] ?? null;
            $value = is_string($value) || is_int($value) ? trim((string) $value) : '';

            if ($value === '') {
                return null;
            }

            array_unshift($chain, $value);
            $cursor = $schema->field($cursor)?->dependsOn;
        }

        return [$schema->countryCode(), ...$chain];
    }

    /** A blank select binds to '' in Livewire, which is not an id. */
    private function id(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function datasetVersion(): string
    {
        return (string) InstalledVersions::getPrettyVersion('commerceguys/addressing');
    }
}
