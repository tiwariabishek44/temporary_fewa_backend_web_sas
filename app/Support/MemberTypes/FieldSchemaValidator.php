<?php

namespace App\Support\MemberTypes;

use Illuminate\Validation\ValidationException;

/**
 * Validates + normalizes a CURATED member-type's per-entry `field_schema`.
 *
 * Pure (no DB, no Livewire): it takes the raw working array off the component,
 * enforces the curated rules, and returns a clean, canonical schema ready to
 * persist to `member_types.field_schema`. Errors are keyed to the offending
 * field/option path (`fieldSchema.<i>.<key>`) so the Livewire component can
 * surface them inline against the right input via `@error`.
 *
 * Curated v1 deliberately omits file/document/location field types — those
 * belong to registration mode (a later task).
 */
class FieldSchemaValidator
{
    /**
     * The only field types a curated type may use.
     *
     * @var list<string>
     */
    public const TYPES = [
        'text',
        'textarea',
        'richtext',
        'number',
        'date',
        'select',
        'image',
        'url',
    ];

    private const SLUG_PATTERN = '/^[a-z][a-z0-9_]*$/';

    /**
     * Validate a raw schema and return its normalized form.
     *
     * Normalization:
     *  - each field carries every key (slug, label_en, label_ne, type, required,
     *    public_visible, order, options) with sane defaults;
     *  - `order` is re-sequenced 0,1,2,… from array position (the UI controls
     *    order by row position, not the numeric field);
     *  - `options` is null for non-select types, and a clean list of
     *    `{value, label_en, label_ne}` for select types.
     *
     * @param  array<int, array<string, mixed>>  $schema
     * @return array<int, array<string, mixed>>
     *
     * @throws ValidationException keyed by `fieldSchema.<i>.<key>`
     */
    public function validate(array $schema): array
    {
        $errors = [];
        $normalized = [];
        $seenSlugs = [];

        foreach (array_values($schema) as $i => $rawField) {
            $field = is_array($rawField) ? $rawField : [];

            $slug = trim((string) ($field['slug'] ?? ''));
            $labelEn = trim((string) ($field['label_en'] ?? ''));
            $type = (string) ($field['type'] ?? '');

            // slug — required, snake_case, unique within this schema.
            if ($slug === '') {
                $errors["fieldSchema.{$i}.slug"][] = 'Field slug is required.';
            } elseif (! preg_match(self::SLUG_PATTERN, $slug)) {
                $errors["fieldSchema.{$i}.slug"][] = 'Field slug must be snake_case (lowercase letters, numbers, underscores; starting with a letter).';
            } elseif (isset($seenSlugs[$slug])) {
                $errors["fieldSchema.{$i}.slug"][] = "Duplicate field slug \"{$slug}\" — each field needs a unique slug.";
            } else {
                $seenSlugs[$slug] = true;
            }

            // label_en — required.
            if ($labelEn === '') {
                $errors["fieldSchema.{$i}.label_en"][] = 'English label is required.';
            }

            // type — must be in the curated palette.
            if (! in_array($type, self::TYPES, true)) {
                $errors["fieldSchema.{$i}.type"][] = 'Invalid field type for a curated member type.';
            }

            $options = null;
            if ($type === 'select') {
                $options = $this->normalizeOptions($field['options'] ?? [], $i, $errors);
            }

            $normalized[] = [
                'slug' => $slug,
                'label_en' => $labelEn,
                'label_ne' => trim((string) ($field['label_ne'] ?? '')),
                'type' => $type,
                'required' => (bool) ($field['required'] ?? false),
                'public_visible' => (bool) ($field['public_visible'] ?? false),
                'order' => $i,
                'options' => $options,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    /**
     * Normalize + validate the option list of a select field. Mirrors the
     * BusinessDirectory FieldsConfig shape: each option is
     * `{value, label_en, label_ne}`. A select must have ≥1 option and every
     * option needs a non-empty value.
     *
     * @param  mixed  $rawOptions
     * @param  array<string, array<int, string>>  $errors
     * @return array<int, array<string, string>>
     */
    private function normalizeOptions($rawOptions, int $fieldIndex, array &$errors): array
    {
        $rawOptions = is_array($rawOptions) ? array_values($rawOptions) : [];

        if ($rawOptions === []) {
            $errors["fieldSchema.{$fieldIndex}.options"][] = 'A select field needs at least one option.';

            return [];
        }

        $clean = [];
        foreach ($rawOptions as $j => $rawOption) {
            $option = is_array($rawOption) ? $rawOption : [];
            $value = trim((string) ($option['value'] ?? ''));

            if ($value === '') {
                $errors["fieldSchema.{$fieldIndex}.options.{$j}.value"][] = 'Option value is required.';
            }

            $clean[] = [
                'value' => $value,
                'label_en' => trim((string) ($option['label_en'] ?? '')),
                'label_ne' => trim((string) ($option['label_ne'] ?? '')),
            ];
        }

        return $clean;
    }
}
