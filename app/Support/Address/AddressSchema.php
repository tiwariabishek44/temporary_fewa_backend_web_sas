<?php

namespace App\Support\Address;

/**
 * The ordered field list for one country, in the order that country writes an
 * address. Produced by `AddressSchemaResolver::for()`; consumed by the Blade
 * picker, the validator, and (Phase 2) the address-schema API endpoint.
 */
final class AddressSchema
{
    /**
     * @param  list<AddressFieldSpec>  $fields  In the country's own display order.
     */
    public function __construct(
        private readonly string $countryCode,
        private readonly array $fields,
        private readonly string $countryName,
    ) {}

    public function countryCode(): string
    {
        return $this->countryCode;
    }

    /** Localised for the current app locale (e.g. "Nepal" / "नेपाल"). */
    public function countryName(): string
    {
        return $this->countryName;
    }

    /** @return list<AddressFieldSpec> */
    public function fields(): array
    {
        return $this->fields;
    }

    public function field(string $key): ?AddressFieldSpec
    {
        foreach ($this->fields as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    public function has(string $key): bool
    {
        return $this->field($key) !== null;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(static fn (AddressFieldSpec $f): string => $f->key, $this->fields);
    }

    /**
     * @return array{country_code: string, country_name: string, fields: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'country_code' => $this->countryCode,
            'country_name' => $this->countryName,
            'fields' => array_map(static fn (AddressFieldSpec $f): array => $f->toArray(), $this->fields),
        ];
    }
}
