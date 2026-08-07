<?php

namespace App\Support\Address;

/**
 * One field of an address form, as declared by whichever driver resolved the
 * country. This is the single contract that rendering, validation and
 * formatting all read — adding a country adds no code, only data.
 *
 * EVERY ADDRESS FIELD IS A `<select>`. There is no text type and no number type,
 * by owner instruction (2026-07-14): an address is a walk down an administrative
 * hierarchy, and a value that cannot be OFFERED as a choice cannot be TRUSTED as
 * an answer. The rule is enforced structurally rather than conventionally — the
 * class simply cannot express any other type, so no driver can regress it and no
 * renderer needs a branch for it. A country whose only capturable value would be
 * free text (Qatar: no subdivision data at all) therefore has NO fields, and the
 * picker asks for the country and stops.
 *
 * `type` survives as a property, always 'select', purely to keep `toArray()`'s
 * shape stable for the Phase-2 `GET /locations/address-schema` API contract.
 *
 * `key` is always the `addresses` table column the value lands in, so the spec
 * list doubles as the write map:
 *   Nepal : province_id, district_id, local_level_id
 *   Intl  : administrative_area, locality, dependent_locality
 *           (whichever of those the country declares as a real SUBDIVISION tier)
 */
final class AddressFieldSpec
{
    public const TYPE_SELECT = 'select';

    /**
     * @param  string  $key  Column on `addresses` that this field writes to.
     * @param  string  $label  Already localised for the current app locale.
     * @param  list<array{value: int|string, label: string}>  $options  Empty only for a
     *                                                                  dependent tier whose parent is unanswered.
     * @param  string|null  $dependsOn  Key of the parent field whose value narrows this one's options.
     *                                  Options for a dependent field are resolved at render time, not here.
     * @param  list<string>  $rules  Laravel validation rules, WITHOUT the required/nullable rule
     *                               (the caller owns required-ness — see `$required`).
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly bool $required = false,
        public readonly array $options = [],
        public readonly ?string $dependsOn = null,
        public readonly array $rules = [],
    ) {}

    /** Always 'select'. Kept so the serialised API shape does not change. */
    public function type(): string
    {
        return self::TYPE_SELECT;
    }

    /**
     * Serialisable shape. Phase 2 returns exactly this from
     * `GET /api/v1/locations/address-schema`, which is what lets the Flutter
     * app render a new country with no app release.
     *
     * @return array{key: string, label: string, type: string, required: bool, options: list<array{value: int|string, label: string}>, depends_on: string|null, rules: list<string>}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => self::TYPE_SELECT,
            'required' => $this->required,
            'options' => $this->options,
            'depends_on' => $this->dependsOn,
            'rules' => $this->rules,
        ];
    }

    /**
     * Same spec, different options. Used at render time to inject the options
     * of a dependent tier (districts of the chosen province, cities of the
     * chosen state) without the driver needing to know the parent's value.
     *
     * @param  list<array{value: int|string, label: string}>  $options
     */
    public function withOptions(array $options): self
    {
        return new self(
            key: $this->key,
            label: $this->label,
            required: $this->required,
            options: $options,
            dependsOn: $this->dependsOn,
            rules: $this->rules,
        );
    }
}
