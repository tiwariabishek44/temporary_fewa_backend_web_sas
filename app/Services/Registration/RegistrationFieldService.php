<?php

namespace App\Services\Registration;

use App\Models\File;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

class RegistrationFieldService
{
    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\RegistrationField>
     */
    public function fields(bool $includeInactive = false): Collection
    {
        return RegistrationField::query()
            ->when(! $includeInactive, fn ($query) => $query->where('is_active', true))
            ->orderBy('order_index')
            ->orderBy('label_en')
            ->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\MembershipType>
     */
    public function membershipTypes(bool $includeInactive = false): Collection
    {
        return MembershipType::query()
            ->when(! $includeInactive, fn ($query) => $query->where('is_active', true))
            ->orderBy('order_index')
            ->orderBy('code_numeric')
            ->get();
    }

    /**
     * Persist the multi-select "For" assignments for a registration field.
     *
     * @param  array<int, int|string>  $membershipTypeIds
     */
    public function setForMembershipTypes(RegistrationField $field, array $membershipTypeIds): void
    {
        $clean = collect($membershipTypeIds)
            ->map(fn ($v) => (int) $v)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $field->forceFill(['for_membership_type_ids' => $clean])->save();
    }

    /**
     * Active fields assigned to this membership type. Shape preserved from
     * the old matrix API so consumers keep the same envelope: `requirement`
     * is always `'required'` in the new binary model.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public function activeFieldsForMembershipType(int $membershipTypeId): Collection
    {
        return RegistrationField::query()
            ->forMembershipType($membershipTypeId)
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderBy('label_en')
            ->get()
            ->map(fn (RegistrationField $field): array => [
                'id' => $field->id,
                'code' => $field->code,
                'field_type' => $field->field_type,
                'label_en' => $field->label_en,
                'label_ne' => $field->label_ne,
                'placeholder_en' => $field->placeholder_en,
                'placeholder_ne' => $field->placeholder_ne,
                'help_text_en' => $field->help_text_en,
                'help_text_ne' => $field->help_text_ne,
                'options' => $field->options,
                'validation_rules' => $field->validation_rules,
                'requirement' => 'required',
                'order_index' => $field->order_index,
            ])
            ->values();
    }

    /**
     * Validate submitted field values against the configured schema for a
     * membership type. In the binary model every applicable field is
     * required; consumers may pass `nullable` field values for client-side
     * partial submits but the validator will reject them.
     *
     * @param  array<string, mixed>  $values  Keyed by field code
     * @param  int|null  $actingUserId  The authenticated end user submitting the
     *                                   answers (web wizard / user dashboard /
     *                                   mobile sanctum). Null for the admin
     *                                   manual-add flow, where the acting context
     *                                   is an `admin_users` row (not a `users`
     *                                   row) and files are uploaded on behalf.
     *                                   Drives `file`-field ownership enforcement
     *                                   (C1 IDOR fix).
     * @return array<string, mixed> Validated values keyed by field code
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validateFieldValues(array $values, int $membershipTypeId, ?int $actingUserId = null): array
    {
        $fields = $this->activeFieldsForMembershipType($membershipTypeId);

        $rules = [];
        $attributes = [];

        foreach ($fields as $field) {
            $code = $field['code'];

            if ($field['field_type'] === RegistrationField::TYPE_LOCATION) {
                foreach ($this->rulesForLocationField($field) as $key => $keyRules) {
                    $rules['fields.'.$code.'.'.$key] = $keyRules;
                    $attributes['fields.'.$code.'.'.$key] = $field['label_en'].' ('.$key.')';
                }

                continue;
            }

            // File fields store a files.id (single) or array of ids (multiple).
            // Each id must reference an existing `files` row that:
            //   (C1) is OWNED by the acting user — its files.owner_user_id must
            //        equal $actingUserId (or be null for the admin manual-add
            //        flow where the admin uploads on behalf). This closes the
            //        cross-applicant download IDOR: a bare `exists:files,id`
            //        let an attacker reference a victim's file id.
            //   (M1) satisfies the field's own options.accept (mime) and
            //        options.max_kb (size) — a server backstop so mobile (whose
            //        POST /api/v1/files only applies a generic allowlist) and
            //        web enforce the tenant's per-field config identically.
            if ($field['field_type'] === RegistrationField::TYPE_FILE) {
                $multiple = (bool) ($field['options']['multiple'] ?? false);
                $fileRule = $this->ownedFileRule($field, $actingUserId);

                if ($multiple) {
                    $rules['fields.'.$code] = ['required', 'array', 'min:1'];
                    $rules['fields.'.$code.'.*'] = ['integer', 'exists:files,id', $fileRule];
                    $attributes['fields.'.$code] = $field['label_en'];
                    $attributes['fields.'.$code.'.*'] = $field['label_en'];
                } else {
                    $rules['fields.'.$code] = ['required', 'integer', 'exists:files,id', $fileRule];
                    $attributes['fields.'.$code] = $field['label_en'];
                }

                continue;
            }

            $fieldRules = ['required'];
            $fieldRules = array_merge($fieldRules, $this->rulesForFieldType($field));

            $rules['fields.'.$code] = $fieldRules;
            $attributes['fields.'.$code] = $field['label_en'];
        }

        $validated = Validator::make(['fields' => $values], $rules, [], $attributes)->validate();

        return $validated['fields'] ?? [];
    }

    /**
     * Build the closure rule enforcing C1 (ownership) + M1 (accept/max_kb) for a
     * single referenced files.id of a `file` field.
     *
     * Ownership semantics:
     *   - $actingUserId set (web wizard / user dashboard / mobile sanctum): the
     *     file's owner_user_id MUST equal $actingUserId. A foreign id (another
     *     applicant's file) or an unowned/null-owner id is rejected.
     *   - $actingUserId null (admin manual-add): the file's owner_user_id MUST be
     *     null — i.e. an admin-uploaded-on-behalf file, never an applicant's own
     *     upload. This stops an admin reusing an arbitrary applicant's file id.
     *
     * @param  array<string, mixed>  $field
     */
    private function ownedFileRule(array $field, ?int $actingUserId): \Closure
    {
        $options = $field['options'] ?? [];
        $accept = array_values(array_filter((array) ($options['accept'] ?? [])));
        $maxKb = (int) ($options['max_kb'] ?? 0);

        return function (string $attribute, mixed $value, \Closure $fail) use ($accept, $maxKb, $actingUserId): void {
            $fileId = (int) $value;

            if ($fileId <= 0) {
                return; // exists:files,id already reports the missing/invalid id.
            }

            $file = File::query()->find($fileId);

            if ($file === null) {
                return; // exists:files,id already handles non-existent ids.
            }

            // C1 — ownership.
            $ownerMatches = $actingUserId !== null
                ? (int) $file->owner_user_id === $actingUserId
                : $file->owner_user_id === null;

            if (! $ownerMatches) {
                $fail('validation.exists')->translate(['attribute' => $attribute]);

                return;
            }

            // M1 — per-field mime allowlist.
            if (! empty($accept) && ! in_array($file->mime_type, $accept, true)) {
                $fail(__('The :attribute file type is not allowed.', ['attribute' => $attribute]));

                return;
            }

            // M1 — per-field size cap (max_kb is kilobytes; size is bytes).
            if ($maxKb > 0 && (int) $file->size > $maxKb * 1024) {
                $fail(__('The :attribute file is too large.', ['attribute' => $attribute]));
            }
        };
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, list<string>>
     */
    private function rulesForLocationField(array $field): array
    {
        $level = $field['options']['level'] ?? RegistrationField::LOCATION_LEVEL_DISTRICT;

        $rules = [
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
        ];

        if (in_array($level, [RegistrationField::LOCATION_LEVEL_DISTRICT, RegistrationField::LOCATION_LEVEL_LOCAL_LEVEL], true)) {
            $rules['district_id'] = ['required', 'integer', 'exists:districts,id'];
        }

        if ($level === RegistrationField::LOCATION_LEVEL_LOCAL_LEVEL) {
            $rules['local_level_id'] = ['required', 'integer', 'exists:local_levels,id'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<string>
     */
    private function rulesForFieldType(array $field): array
    {
        $rules = [];
        $customRules = $field['validation_rules'] ?? [];

        match ($field['field_type']) {
            RegistrationField::TYPE_TEXT => $this->applyTextRules($rules, $customRules),
            RegistrationField::TYPE_NUMBER => $rules[] = 'numeric',
            RegistrationField::TYPE_EMAIL => $rules[] = 'email',
            RegistrationField::TYPE_PHONE => array_push($rules, 'string', 'max:25'),
            // Date fields accept the structured array {calendar,date,bs} from the
            // composite-date widget (or a legacy plain-string from older mobile clients).
            // Structural validation is delegated to ProcessesCustomFieldDates /
            // DateFieldSubmissionHandler in RegistrationService::completeProfile().
            RegistrationField::TYPE_DATE => null,
            RegistrationField::TYPE_SELECT, RegistrationField::TYPE_RADIO => $this->applyOptionRules($rules, $field),
            RegistrationField::TYPE_CHECKBOX => $rules[] = 'array',
            default => null,
        };

        return $rules;
    }

    private function applyTextRules(array &$rules, array $customRules): void
    {
        $rules[] = 'string';

        if (isset($customRules['max'])) {
            $rules[] = 'max:'.(int) $customRules['max'];
        }

        if (isset($customRules['min'])) {
            $rules[] = 'min:'.(int) $customRules['min'];
        }

        if (isset($customRules['regex'])) {
            $rules[] = 'regex:'.$customRules['regex'];
        }
    }

    private function applyOptionRules(array &$rules, array $field): void
    {
        $rules[] = 'string';

        $options = $field['options'] ?? [];
        $allowedValues = array_column($options, 'value');

        if (! empty($allowedValues)) {
            $rules[] = 'in:'.implode(',', $allowedValues);
        }
    }
}
