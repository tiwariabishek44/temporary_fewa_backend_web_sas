<?php

namespace App\Support\Registration;

use App\Models\RegistrationField;
use App\Support\Forms\CalendarSystem;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Validates + maps a single registration_fields working array to a persistable
 * payload. Extracted from the (to-be-retired) tenant-admin
 * RegistrationFieldManagement::validateField/mapFieldPayload so the superadmin
 * MemberTypesTab can reuse the exact same rules without duplicating them.
 *
 * NOTE: the `code` uniqueness rule and any per-row exists checks query the
 * CURRENT database connection, so callers in the superadmin tab MUST invoke
 * this inside `$tenant->run(...)` (registration_fields lives in the tenant DB).
 *
 * This validator deliberately does NOT validate `for_membership_type_ids` — in
 * the superadmin tab the per-type assignment is applied directly via
 * RegistrationFieldService::setForMembershipTypes, not through a checkbox array.
 */
class FieldValidator
{
    /** Default accepted mimes for a `file` field when none are configured. */
    public const DEFAULT_FILE_ACCEPT = ['application/pdf', 'image/jpeg', 'image/png'];

    /** Default max upload size (KB) for a `file` field when none is configured. */
    public const DEFAULT_FILE_MAX_KB = 5120;

    /**
     * Validate a field working array and return the mapped, persistable payload.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validate(array $field): array
    {
        $type = $field['field_type'] ?? RegistrationField::TYPE_TEXT;

        $rules = [
            'code' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('registration_fields', 'code')->ignore($field['id'] ?? null),
            ],
            'field_type' => ['required', Rule::in(RegistrationField::FIELD_TYPES)],
            'label_en' => ['required', 'string', 'max:200'],
            'label_ne' => ['nullable', 'string', 'max:200'],
            'placeholder_en' => ['nullable', 'string', 'max:200'],
            'placeholder_ne' => ['nullable', 'string', 'max:200'],
            'help_text_en' => ['nullable', 'string'],
            'help_text_ne' => ['nullable', 'string'],
            'validation_rules' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ];

        if (in_array($type, [RegistrationField::TYPE_SELECT, RegistrationField::TYPE_RADIO, RegistrationField::TYPE_CHECKBOX], true)) {
            $rules['options'] = ['required', 'array', 'min:1'];
            $rules['options.*.value'] = ['required', 'string', 'max:120'];
            $rules['options.*.label_en'] = ['required', 'string', 'max:200'];
            $rules['options.*.label_ne'] = ['nullable', 'string', 'max:200'];
        } elseif ($type === RegistrationField::TYPE_LOCATION) {
            $rules['options'] = ['required', 'array'];
            $rules['options.level'] = ['required', Rule::in(RegistrationField::LOCATION_LEVELS)];
        } elseif ($type === RegistrationField::TYPE_DATE) {
            $rules['options'] = ['nullable', 'array'];
            $rules['options.allowed_calendars'] = ['nullable', 'array'];
            $rules['options.allowed_calendars.*'] = [Rule::in(CalendarSystem::ALL)];
        } elseif ($type === RegistrationField::TYPE_FILE) {
            // A file field's settings live in options: accept (allowed mimes),
            // max_kb (upload size cap) and multiple (several uploads). accept may
            // be omitted (defaults applied in mapPayload) but if PROVIDED it must
            // be a non-empty list of mime strings.
            $rules['options'] = ['nullable', 'array'];
            $rules['options.accept'] = ['sometimes', 'array', 'min:1'];
            $rules['options.accept.*'] = ['string', 'max:120'];
            $rules['options.max_kb'] = ['nullable', 'integer', 'min:1', 'max:51200'];
            $rules['options.multiple'] = ['nullable', 'boolean'];
        } else {
            $rules['options'] = ['nullable', 'array'];
        }

        $messages = [
            'code.regex' => __('settings.registration_fields.validation.code_format'),
            'options.required' => __('settings.registration_fields.validation.options_required'),
            'options.min' => __('settings.registration_fields.validation.options_required'),
        ];

        Validator::make($field, $rules, $messages)->validate();

        return $this->mapPayload($field);
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function mapPayload(array $field): array
    {
        $type = $field['field_type'];
        $options = $field['options'] ?? null;

        if ($type === RegistrationField::TYPE_LOCATION) {
            $options = ['level' => $options['level'] ?? RegistrationField::LOCATION_LEVEL_DISTRICT];
        } elseif (in_array($type, [RegistrationField::TYPE_SELECT, RegistrationField::TYPE_RADIO, RegistrationField::TYPE_CHECKBOX], true)) {
            $options = ! empty($options) ? array_values($options) : null;
        } elseif ($type === RegistrationField::TYPE_DATE) {
            $calendars = is_array($options['allowed_calendars'] ?? null)
                ? array_values(array_filter(
                    $options['allowed_calendars'],
                    static fn (mixed $c): bool => in_array($c, CalendarSystem::ALL, true)
                ))
                : [];
            $options = $calendars !== [] ? ['allowed_calendars' => $calendars] : null;
        } elseif ($type === RegistrationField::TYPE_FILE) {
            // Normalize the file settings with sensible defaults so a created
            // file field is always renderable + uploadable on every surface.
            $accept = $options['accept'] ?? null;
            $accept = is_array($accept)
                ? array_values(array_filter(array_map(
                    static fn (mixed $m): string => trim((string) $m),
                    $accept,
                ), static fn (string $m): bool => $m !== ''))
                : [];

            $options = [
                'accept' => $accept !== [] ? $accept : self::DEFAULT_FILE_ACCEPT,
                'max_kb' => isset($options['max_kb']) ? (int) $options['max_kb'] : self::DEFAULT_FILE_MAX_KB,
                'multiple' => (bool) ($options['multiple'] ?? false),
            ];
        } else {
            $options = null;
        }

        return [
            'code' => Str::snake($field['code']),
            'field_type' => $type,
            'label_en' => $field['label_en'],
            'label_ne' => $field['label_ne'] ?? null,
            'placeholder_en' => $field['placeholder_en'] ?? null,
            'placeholder_ne' => $field['placeholder_ne'] ?? null,
            'help_text_en' => $field['help_text_en'] ?? null,
            'help_text_ne' => $field['help_text_ne'] ?? null,
            'options' => $options,
            'validation_rules' => ! empty($field['validation_rules']) ? $field['validation_rules'] : null,
            'is_active' => (bool) ($field['is_active'] ?? false),
        ];
    }
}
