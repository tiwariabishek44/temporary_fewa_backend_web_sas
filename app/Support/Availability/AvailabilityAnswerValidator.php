<?php

namespace App\Support\Availability;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Support\Forms\FieldType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\ExcludeIf;
use Illuminate\Validation\Rules\In;

/**
 * Compiles an AvailabilityNetwork's field definitions into a Laravel rules array
 * for an owner's submitted answers. Keys are namespaced under `custom_fields.<key>`
 * so the request only validates (and only persists) the answers it expects.
 *
 * This is the Availability-module analogue of
 * App\Services\Forms\FormValidationRuleBuilder (keyed `answers.<key>`); the network
 * fields carry the SAME json columns (validation_json {min,max,regex}, options_json
 * [{value,...}], settings_json, conditional_json) and use the SAME FieldType
 * vocabulary, so the per-type rule fragments mirror that builder arm-for-arm.
 *
 * Scope differences from the form builder:
 *   - The `available` boolean is validated separately by the caller, NOT here.
 *   - Pure rules-builder: no persistence, no side effects.
 *
 * Nested expansions:
 *   - checkbox → `custom_fields.<key>` is array + `custom_fields.<key>.*` validates
 *     each selected option value.
 *   - location → nested keys `custom_fields.<key>.province_id|district_id|
 *     local_level_id` (depth limited by settings_json.deepest_level); the bare
 *     `custom_fields.<key>` is not a rule line.
 */
class AvailabilityAnswerValidator
{
    private const LOCATION_LEVELS = [
        'province' => ['key' => 'province_id', 'table' => 'provinces'],
        'district' => ['key' => 'district_id', 'table' => 'districts'],
        'local_level' => ['key' => 'local_level_id', 'table' => 'local_levels'],
    ];

    private const LEVEL_ORDER = ['province', 'district', 'local_level'];

    /**
     * Server-side default mime allow-list applied when the admin left a file
     * field's `accept` empty. Intentionally conservative: documents + images
     * only, NO executable/script/markup types (php, phtml, svg, html, htm, exe,
     * sh, js) — an empty `accept` must never compile to "any type accepted".
     */
    private const DEFAULT_FILE_MIMES = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];

    /** Hard size ceiling (KB) applied whenever the admin left `max_kb` unset. */
    private const DEFAULT_FILE_MAX_KB = 10240; // 10 MB

    /** Cap on how many files a `multiple` file field may receive in one submit. */
    private const DEFAULT_FILE_COUNT_MAX = 10;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(AvailabilityNetwork $network): array
    {
        $rules = [];

        foreach ($network->fields as $field) {
            // A field carrying a conditional is dropped from validation entirely
            // when its condition is NOT met against the submitted answers. The
            // `excludeIf` rule is prepended to EVERY key the field expands to (the
            // base, the `.*` element rule, and location sub-keys) so nested
            // expansions are excluded too. An unconditional field gets no exclude
            // rule.
            $exclude = $this->excludeRuleFor($field);

            foreach ($this->rulesForField($field) as $key => $ruleSet) {
                $rules[$key] = $exclude === null
                    ? $ruleSet
                    : array_merge([$exclude], $ruleSet);
            }
        }

        return $rules;
    }

    /**
     * The `excludeIf` rule for a conditional field, or null when the field is
     * unconditional. The closure is evaluated at validation time and reads the
     * live submitted answers, so it always reflects what the owner posted.
     */
    private function excludeRuleFor(AvailabilityNetworkField $field): ?ExcludeIf
    {
        $conditional = $field->conditional_json ?? null;

        if (! is_array($conditional) || ($conditional['source_key'] ?? '') === '') {
            return null;
        }

        // Exclude the field when its condition is NOT met.
        return Rule::excludeIf(fn (): bool => ! $this->conditionMet($conditional));
    }

    /**
     * Decide whether a single condition is satisfied by the current request's
     * submitted answers. Null-safe: a malformed/partial conditional resolves to
     * "not met" so a misconfigured field never silently becomes required.
     *
     *   - `filled`  ⇒ the source answer is non-empty (empty array/string/null all
     *                 count as not-filled — handles checkbox groups posting an array).
     *   - `equals`  ⇒ the source answer string-equals the configured value; for a
     *                 checkbox source (array answer) the value must be CONTAINED
     *                 in the selected set.
     *
     * @param  array<string, mixed>  $conditional
     */
    private function conditionMet(array $conditional): bool
    {
        $sourceKey = $conditional['source_key'] ?? null;
        if (! is_string($sourceKey) || $sourceKey === '') {
            return false;
        }

        $operator = $conditional['operator'] ?? 'filled';
        $answer = request()->input('custom_fields.'.$sourceKey);

        if ($operator === 'equals') {
            $expected = (string) ($conditional['value'] ?? '');

            // Checkbox source: the answer is an array of selected values; the
            // condition holds when the expected value is one of them.
            if (is_array($answer)) {
                return in_array($expected, array_map('strval', $answer), true);
            }

            return $answer !== null && (string) $answer === $expected;
        }

        // Default operator: `filled`.
        if (is_array($answer)) {
            return $answer !== [];
        }

        return $answer !== null && $answer !== '';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rulesForField(AvailabilityNetworkField $field): array
    {
        $base = 'custom_fields.'.$field->key;

        return match ($field->type) {
            FieldType::CHECKBOX => $this->checkboxRules($field, $base),
            FieldType::FILE => $this->fileRules($field, $base),
            FieldType::LOCATION => $this->locationRules($field, $base),
            default => [$base => $this->scalarRules($field)],
        };
    }

    /**
     * @return array<int, mixed>
     */
    private function scalarRules(AvailabilityNetworkField $field): array
    {
        $rules = [$this->presence($field)];
        $validation = $field->validation_json ?? [];

        switch ($field->type) {
            case FieldType::NUMBER:
                $rules[] = 'numeric';
                $this->appendMinMax($rules, $validation);
                break;
            case FieldType::EMAIL:
                $rules[] = 'string';
                $rules[] = 'email';
                $rules[] = 'max:255';
                break;
            case FieldType::URL:
                $rules[] = 'string';
                $rules[] = 'url';
                $rules[] = 'max:2000';
                break;
            case FieldType::DATE:
                // The composite calendar widget submits an array {calendar, date?, bs?}.
                // Content validation happens downstream; here we only assert the shape.
                $rules[] = 'array';
                break;
            case FieldType::PHONE:
                $rules[] = 'string';
                $rules[] = 'max:'.($validation['max'] ?? 30);
                break;
            case FieldType::SELECT:
            case FieldType::RADIO:
                $rules[] = 'string';
                $rules[] = $this->inRule($field);
                break;
            case FieldType::TEXT:
            case FieldType::TEXTAREA:
            default:
                $rules[] = 'string';
                $this->appendStringMax($rules, $validation, $field->type);
                break;
        }

        $this->appendRegex($rules, $validation);

        return array_values(array_filter($rules, fn ($r) => $r !== null && $r !== ''));
    }

    /**
     * Checkbox: the base value is an array; each element must be a valid option.
     *
     * @return array<string, array<int, mixed>>
     */
    private function checkboxRules(AvailabilityNetworkField $field, string $base): array
    {
        return [
            $base => [$this->presence($field), 'array'],
            $base.'.*' => ['string', $this->inRule($field)],
        ];
    }

    /**
     * File: single → `file|mimes|max`; multiple → array + per-file `.*` rules.
     *
     * Hardened defaults (a bare `['file']` rule would otherwise accept ANY type,
     * ANY size, and — for multiple — UNLIMITED count):
     *   - empty `accept`  → conservative server-side mime allow-list.
     *   - unset `max_kb`  → hard size ceiling (DEFAULT_FILE_MAX_KB).
     *   - `multiple`      → the array rule gets a count cap.
     *
     * @return array<string, array<int, mixed>>
     */
    private function fileRules(AvailabilityNetworkField $field, string $base): array
    {
        $settings = $field->settings_json ?? [];
        $multiple = (bool) ($settings['multiple'] ?? false);

        $fileRules = ['file'];

        $accept = $settings['accept'] ?? null;
        if (is_array($accept) && $accept !== []) {
            // settings_json.accept holds extensions/mimes (e.g. ['pdf','jpg']).
            $fileRules[] = 'mimes:'.implode(',', array_map('strval', $accept));
        } else {
            // Empty accept must NOT mean "any type".
            $fileRules[] = 'mimes:'.implode(',', self::DEFAULT_FILE_MIMES);
        }

        // Always bound the size. Honor admin's max_kb when set; else hard ceiling.
        $fileRules[] = 'max:'.(! empty($settings['max_kb'])
            ? (int) $settings['max_kb']
            : self::DEFAULT_FILE_MAX_KB);

        if ($multiple) {
            return [
                $base => [$this->presence($field), 'array', 'max:'.self::DEFAULT_FILE_COUNT_MAX],
                $base.'.*' => $fileRules,
            ];
        }

        return [
            $base => array_merge([$this->presence($field)], $fileRules),
        ];
    }

    /**
     * Location: expand to province/district/local_level depth from
     * settings_json.deepest_level (default local_level). When required, EVERY
     * iterated level is required; levels beyond deepest_level are excluded (the
     * loop breaks). A non-required field leaves all levels nullable but still
     * validates existence of any supplied value.
     *
     * @return array<string, array<int, mixed>>
     */
    private function locationRules(AvailabilityNetworkField $field, string $base): array
    {
        $settings = $field->settings_json ?? [];
        $deepest = $settings['deepest_level'] ?? 'local_level';
        $maxIndex = array_search($deepest, self::LEVEL_ORDER, true);
        if ($maxIndex === false) {
            $maxIndex = count(self::LEVEL_ORDER) - 1;
        }

        $required = (bool) $field->is_required;
        $rules = [];

        foreach (self::LEVEL_ORDER as $index => $level) {
            if ($index > $maxIndex) {
                break;
            }

            $meta = self::LOCATION_LEVELS[$level];
            $presence = $required ? 'required' : 'nullable';

            $rules[$base.'.'.$meta['key']] = [
                $presence,
                'integer',
                'exists:'.$meta['table'].',id',
            ];
        }

        return $rules;
    }

    // Copied from App\Services\Forms\FormValidationRuleBuilder (pure helper) —
    // do not diverge without updating both.
    private function presence(AvailabilityNetworkField $field): string
    {
        return $field->is_required ? 'required' : 'nullable';
    }

    /**
     * Build an Illuminate `In` rule object (not an `in:a,b` string) so option
     * values containing commas validate correctly — the string form would split
     * "Yes, I agree" into two bogus options.
     */
    private function inRule(AvailabilityNetworkField $field): In
    {
        $values = collect($field->options_json ?? [])
            ->pluck('value')
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->map('strval')
            ->all();

        return Rule::in($values);
    }

    /**
     * @param  array<int, mixed>  $rules
     * @param  array<string, mixed>  $validation
     */
    private function appendMinMax(array &$rules, array $validation): void
    {
        if (isset($validation['min']) && $validation['min'] !== '' && $validation['min'] !== null) {
            $rules[] = 'min:'.$validation['min'];
        }
        if (isset($validation['max']) && $validation['max'] !== '' && $validation['max'] !== null) {
            $rules[] = 'max:'.$validation['max'];
        }
    }

    /**
     * @param  array<int, mixed>  $rules
     * @param  array<string, mixed>  $validation
     */
    private function appendStringMax(array &$rules, array $validation, string $type): void
    {
        if (isset($validation['max']) && $validation['max'] !== '' && $validation['max'] !== null) {
            $rules[] = 'max:'.$validation['max'];

            return;
        }

        // Sensible defaults so an unbounded string can't be abused.
        $rules[] = 'max:'.($type === FieldType::TEXTAREA ? 5000 : 500);
    }

    /**
     * @param  array<int, mixed>  $rules
     * @param  array<string, mixed>  $validation
     */
    private function appendRegex(array &$rules, array $validation): void
    {
        $regex = $validation['regex'] ?? null;
        if (is_string($regex) && trim($regex) !== '') {
            $rules[] = 'regex:'.$this->normalizeRegex($regex);
        }
    }

    /**
     * Copied from App\Services\Forms\FormValidationRuleBuilder::normalizeRegex
     * (pure helper) — do not diverge without updating both.
     *
     * Admins enter a bare pattern (e.g. ^[A-Z]{3}$); Laravel's `regex:` rule
     * needs delimiters. Only treat the pattern as pre-delimited when it begins
     * with an explicitly recognized delimiter character. Otherwise wrap + escape
     * embedded slashes.
     */
    private function normalizeRegex(string $pattern): string
    {
        $pattern = trim($pattern);

        $delimiters = ['/', '#', '~', '!', '@'];
        if (strlen($pattern) >= 2 && in_array($pattern[0], $delimiters, true)) {
            return $pattern;
        }

        return '/'.str_replace('/', '\/', $pattern).'/';
    }
}
