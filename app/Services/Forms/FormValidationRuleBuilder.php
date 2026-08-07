<?php

namespace App\Services\Forms;

use App\Models\Form;
use App\Models\FormField;
use App\Support\Forms\FieldType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\ExcludeIf;
use Illuminate\Validation\Rules\In;

/**
 * Compiles a Form's field definitions into a Laravel rules array for the public
 * submit request. Keys are namespaced under `answers.<key>` so the request only
 * validates (and only persists) the answers it expects.
 *
 * Nested expansions:
 *   - checkbox / multiple-file → `answers.<key>` is array + `answers.<key>.*`
 *     validates each element.
 *   - location → three nested keys `answers.<key>.province_id|district_id|
 *     local_level_id` (depth limited by settings_json.deepest_level); the bare
 *     `answers.<key>` is not a rule line.
 *
 * Per-type fragments mirror spec §4. min/max/regex come from validation_json;
 * option sets from options_json; file mimes/size from settings_json.
 */
class FormValidationRuleBuilder
{
    private const LOCATION_LEVELS = [
        'province' => ['key' => 'province_id', 'table' => 'provinces'],
        'district' => ['key' => 'district_id', 'table' => 'districts'],
        'local_level' => ['key' => 'local_level_id', 'table' => 'local_levels'],
    ];

    private const LEVEL_ORDER = ['province', 'district', 'local_level'];

    /**
     * Server-side default mime allow-list applied when the admin left a file
     * field's `accept` empty. Intentionally conservative: documents + every
     * RASTER image type, but NO executable/script/markup types (php, phtml,
     * svg, html, htm, exe, sh, js) — an empty `accept` must never compile to
     * "any type accepted".
     *
     * SVG is deliberately EXCLUDED: it is XML that can carry <script>/foreignObject
     * and would be a stored-XSS/exec vector if served or previewed inline. The
     * added raster formats (webp/gif/bmp/avif/heic/tiff/ico) are inert pixel data.
     */
    private const DEFAULT_FILE_MIMES = [
        'jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt',
        'webp', 'gif', 'bmp', 'avif', 'heic', 'tiff', 'ico',
    ];

    /**
     * Mime allow-list for the IMAGE field type (photo uploader that is auto
     * cover-cropped on submit). Web-decodable rasters only — the ones the Laravel
     * `image` rule and getimagesize()/GD can actually read, so the server-side
     * crop can run. SVG is excluded (same XSS reasoning as DEFAULT_FILE_MIMES).
     */
    private const IMAGE_FIELD_MIMES = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'avif'];

    /**
     * Per-side pixel ceiling for an IMAGE upload. The public form is anonymous,
     * so an untrusted member could otherwise post a "decompression bomb" — a tiny
     * on-disk file that decodes to an enormous bitmap and OOMs the crop step
     * (a GD `memory_limit` FATAL is NOT a \Throwable, so a try/catch can't save
     * it). The Laravel `dimensions` rule reads only the image header (cheap
     * getimagesize), so the bomb is rejected at request validation and never
     * reaches the decoder. 6000×6000 (36MP) is generous for member/profile
     * photos while staying well under any sane memory budget.
     */
    private const IMAGE_MAX_DIMENSION = 6000;

    /** Hard size ceiling (KB) applied whenever the admin left `max_kb` unset. */
    private const DEFAULT_FILE_MAX_KB = 10240; // 10 MB

    /** Cap on how many files a `multiple` file field may receive in one submit. */
    private const DEFAULT_FILE_COUNT_MAX = 10;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function build(Form $form): array
    {
        $rules = [];

        foreach ($form->fields as $field) {
            // A field carrying a conditional is dropped from validation entirely
            // when its condition is NOT met against the submitted answers: it is
            // neither required nor validated, and any stray posted value is
            // removed from validated(). `excludeIf` is prepended to EVERY rule
            // key the field expands to (the base, the `.*` element rule, and the
            // location sub-keys) so nested expansions are excluded too. A field
            // with no conditional gets no exclude rule and behaves exactly as
            // before.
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
     * live submitted answers, so it always reflects what the respondent posted.
     */
    private function excludeRuleFor(FormField $field): ?ExcludeIf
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
     *   - `filled`  ⇒ the source answer is non-empty (an empty array, empty
     *                 string, or null all count as not-filled — handles checkbox
     *                 groups posting an array).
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
        $answer = request()->input('answers.'.$sourceKey);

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
    private function rulesForField(FormField $field): array
    {
        $base = 'answers.'.$field->key;

        return match ($field->type) {
            FieldType::CHECKBOX => $this->checkboxRules($field, $base),
            FieldType::FILE => $this->fileRules($field, $base),
            FieldType::IMAGE => $this->imageRules($field, $base),
            FieldType::LOCATION => $this->locationRules($field, $base),
            default => [$base => $this->scalarRules($field)],
        };
    }

    /**
     * Image: a single uploaded photo. It MUST be a real image within the size
     * ceiling — but we do NOT enforce the configured aspect ratio here. The
     * member may upload any ratio; FormSubmissionService auto cover-crops the
     * stored file to the chosen ratio, so rejecting an off-ratio upload would
     * defeat the "automatically fit" contract. The `image` rule + a raster mimes
     * allow-list keep out non-images (and svg), and `max:` bounds the size.
     *
     * @return array<string, array<int, mixed>>
     */
    private function imageRules(FormField $field, string $base): array
    {
        $settings = $field->settings_json ?? [];

        $max = ! empty($settings['max_kb'])
            ? (int) $settings['max_kb']
            : self::DEFAULT_FILE_MAX_KB;

        return [
            $base => [
                $this->presence($field),
                'file',
                'image',
                'mimes:'.implode(',', self::IMAGE_FIELD_MIMES),
                // Reject decompression bombs at validation, BEFORE the crop
                // decoder ever touches the pixels (getimagesize header read only).
                'dimensions:max_width='.self::IMAGE_MAX_DIMENSION.',max_height='.self::IMAGE_MAX_DIMENSION,
                'max:'.$max,
            ],
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function scalarRules(FormField $field): array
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
                // Real content validation is done by DateFieldSubmissionHandler::process()
                // in FormSubmissionService; here we only assert the shape is an array.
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
    private function checkboxRules(FormField $field, string $base): array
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
     *   - empty `accept`  → fall back to a conservative server-side mime
     *     allow-list (docs + images only; NO php/svg/html/exe/sh/js).
     *   - unset `max_kb`  → always append a hard size ceiling (DEFAULT_FILE_MAX_KB).
     *   - `multiple`      → the array rule gets a count cap so a submitter can't
     *     attach unlimited files.
     *
     * @return array<string, array<int, mixed>>
     */
    private function fileRules(FormField $field, string $base): array
    {
        $settings = $field->settings_json ?? [];
        $multiple = (bool) ($settings['multiple'] ?? false);

        $fileRules = ['file'];

        $accept = $settings['accept'] ?? null;
        if (is_array($accept) && $accept !== []) {
            // settings_json.accept holds extensions/mimes (e.g. ['pdf','jpg']).
            $fileRules[] = 'mimes:'.implode(',', array_map('strval', $accept));
        } else {
            // Empty accept must NOT mean "any type" — pin to a safe default set
            // that excludes executables/scripts/markup.
            $fileRules[] = 'mimes:'.implode(',', self::DEFAULT_FILE_MIMES);
        }

        // Always bound the size. Honor the admin's max_kb when set; otherwise
        // apply the hard ceiling so an unset value can't mean "unlimited".
        $fileRules[] = 'max:'.(! empty($settings['max_kb'])
            ? (int) $settings['max_kb']
            : self::DEFAULT_FILE_MAX_KB);

        if ($multiple) {
            return [
                // Cap the array so a submitter can't attach unlimited files.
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
     * settings_json.deepest_level (default local_level). When the field is
     * required, EVERY iterated level (province through deepest_level) is required
     * — otherwise a respondent could submit only a province and pass. Levels
     * beyond deepest_level are excluded entirely (the loop breaks), so this never
     * forces a level the admin chose not to collect. A non-required field leaves
     * all levels nullable but still validates existence of any supplied value.
     *
     * @return array<string, array<int, mixed>>
     */
    private function locationRules(FormField $field, string $base): array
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

    private function presence(FormField $field): string
    {
        return $field->is_required ? 'required' : 'nullable';
    }

    /**
     * Build an Illuminate `In` rule object (not an `in:a,b` string) so option
     * values containing commas validate correctly — the string form would split
     * "Yes, I agree" into two bogus options.
     */
    private function inRule(FormField $field): In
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
     * Admins enter a bare pattern (e.g. ^[A-Z]{3}$); Laravel's `regex:` rule
     * needs delimiters. Only treat the pattern as pre-delimited when it begins
     * with an explicitly recognized delimiter character — a heuristic that
     * inspects the last char is fragile (a bare pattern can legitimately end in
     * a non-alnum like `$` or `]`). Otherwise wrap + escape embedded slashes.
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
