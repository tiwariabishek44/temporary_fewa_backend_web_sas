# BS/AD Calendar — Plan 2a: Form Builder Integration

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development. Steps use checkbox (`- [ ]`) syntax. This plan wires the already-built shared core into the **Form Builder** (the `forms`/`form_fields` public-form system) — the one builder whose public form submits via plain HTML POST, so the existing `<x-forms.composite-date>` works as-is. Validating this end-to-end (incl. a real browser smoke) locks the pattern before the Livewire trio (Plan 2b–2d).

**Goal:** An admin can mark a Form Builder **date** field as AD / BS / both; the public form renders the composite day/month/year widget; submissions are canonicalized (AD in slot + `__bs` sibling) and stored in `form_submissions.answers`.

**Branch:** `feature/bs-ad-calendar-date-fields` (continue on it). **Worktree:** `web/.worktrees/feature-bs-ad-calendar-date-fields` (own vendor + bsad_100/101 DB).

## Global Constraints
- Calendars are lowercase `'ad'`/`'bs'` everywhere (the explorers' `'AD'/'BS'` drafts are WRONG — `CalendarSystem` uses lowercase).
- `allowed_calendars` for Form Builder lives in the existing `form_fields.settings_json` (cast to array in `FormField`). **No migration.**
- Reuse the shipped shared core unchanged: `<x-forms.composite-date>` (props `name, allowed, mode, value, valueBs, required, locale, default`; submits `name[calendar]`, `name[date]`, `name[bs][y|m|d]`), `DateFieldSubmissionHandler::process($key,$allowed,$tenantDefault,$input)` → `['values'=>[...], 'error'=>?]` with `values` holding `key`(AD `Y-m-d`) and optional `key__bs`, `CalendarSystem::normalize($allowed,$default)`, `DateFieldCalendarConfig::fromSettings()` (`defaultCalendar`,`bothRenderMode`).
- Storage invariant: `form_submissions.answers[key]` = canonical AD string; `answers[key.'__bs']` = `{y,m,d}` only when BS entered.
- Commit discipline: every commit chains `[ "$(git branch --show-current)" = "feature/bs-ad-calendar-date-fields" ]` and stages explicit paths only.
- Worktree test runner already set up. Run focused tests per task; full date-related suite before final.
- Design tokens for admin UI (border-border/bg-surface/text-text/text-text-muted/text-status-danger, no `dark:`). Bilingual labels in `lang/en` + `lang/ne`.

---

### Task 1: Admin — `allowed_calendars` multi-select on date fields

**Files (verify exact lines by reading; the explorer mapped approximate locations):**
- Modify: `app/Livewire/Admin/Forms/FormBuilder.php` — `blankSettings()` (~431), `compactSettings()` (~461-481), `fieldRules()` (~340-364)
- Modify: `resources/views/livewire/admin/forms/form-builder.blade.php` — after the `location` settings block (~349)
- Modify (labels): `lang/en/*.php` + `lang/ne/*.php` (the file the form-builder blade pulls labels from; reuse `__()` keys consistent with siblings)
- Test: `tests/Feature/Admin/Forms/FormBuilderCalendarTest.php`

**Behavior:** When the field modal `type === 'date'`, show two checkboxes (AD / BS) bound to `field.settings_json.allowed_calendars`. Persist only for date fields (strip for others in `compactSettings`).

- [ ] **Step 1: Failing test** — `FormBuilderCalendarTest`: create a form, open the builder, add a `date` field with `settings_json.allowed_calendars = ['ad','bs']`, save, assert the persisted `FormField.settings_json['allowed_calendars'] === ['ad','bs']`; add a `text` field and assert it has no `allowed_calendars`. (Mirror an existing `FormBuilder` Livewire test for auth/setup.)
- [ ] **Step 2: Run → fails.**
- [ ] **Step 3: Implement.**
  - `blankSettings()`: add `'allowed_calendars' => []` to the returned array.
  - `compactSettings(string $type, array $settings)`: add a branch
    ```php
    if ($type === \App\Support\Forms\FieldType::DATE) {
        $allowed = array_values(array_filter(
            (array) ($settings['allowed_calendars'] ?? []),
            fn ($c) => in_array($c, \App\Support\Forms\CalendarSystem::ALL, true)
        ));
        return $allowed ? ['allowed_calendars' => $allowed] : [];
    }
    ```
  - `fieldRules()`: add
    ```php
    'field.settings_json.allowed_calendars' => ['nullable', 'array'],
    'field.settings_json.allowed_calendars.*' => ['string', \Illuminate\Validation\Rule::in(\App\Support\Forms\CalendarSystem::ALL)],
    ```
  - Blade: after the location block, add (design tokens, bilingual `__()`):
    ```blade
    @if (($field['type'] ?? null) === 'date')
        <div class="border border-border bg-surface-alt/40 p-4">
            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('forms.allowed_calendars') }}</label>
            <div class="mt-2 flex gap-4">
                <label class="flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" wire:model="field.settings_json.allowed_calendars" value="ad" class="h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                    {{ __('forms.calendar_ad') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" wire:model="field.settings_json.allowed_calendars" value="bs" class="h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                    {{ __('forms.calendar_bs') }}
                </label>
            </div>
            <p class="mt-1 text-xs text-text-muted">{{ __('forms.allowed_calendars_help') }}</p>
            @error('field.settings_json.allowed_calendars') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
        </div>
    @endif
    ```
  - Add the `forms.allowed_calendars*`, `forms.calendar_ad`, `forms.calendar_bs` keys to en + ne lang files (match where other `forms.*` keys live).
- [ ] **Step 4: Run → passes.**
- [ ] **Step 5: Commit** (`app/Livewire/Admin/Forms/FormBuilder.php`, the blade, the two lang files, the test) — branch-verified.

---

### Task 2: Public render — swap the date partial to the composite widget

**Files:**
- Modify: `resources/views/public/forms/partials/field-date.blade.php`
- Test: a render assertion (extend `tests/Feature/...` that renders a public form with a date field, OR a focused Blade render test) asserting the composite widget markup (`data-composite-date`, the `answers[<key>][calendar]` name) appears, and for an AD+BS field both groups render.

- [ ] **Step 1: Failing test** — render a published form containing a `date` field whose `settings_json.allowed_calendars=['ad','bs']`; assert the response HTML contains `name="answers[<key>][calendar]"` and `name="answers[<key>][bs][y]"` (composite present, not a bare `<input type=date>`). (Find how existing public-form tests render — `app/Http/Controllers` for the public form show route.)
- [ ] **Step 2: Run → fails.**
- [ ] **Step 3: Implement** — replace the single `<input type=date>` with:
  ```blade
  @php
      $cfg = \App\Support\Forms\DateFieldCalendarConfig::fromSettings();
      $allowed = \App\Support\Forms\CalendarSystem::normalize($field->settings_json['allowed_calendars'] ?? null, $cfg->defaultCalendar);
      $valueBs = old('answers.'.$field->key.'__bs');
  @endphp
  <x-forms.composite-date
      :name="'answers['.$field->key.']'"
      :allowed="$allowed"
      :mode="$cfg->bothRenderMode"
      :default="$cfg->defaultCalendar"
      :value="old('answers.'.$field->key)"
      :value-bs="$valueBs"
      :required="$field->is_required"
      :locale="$locale"
      :id="'field_'.$field->key"
  />
  ```
  Keep the existing `@include('...._label')` + `@error('answers.'.$field->key)` wrapper around it.
- [ ] **Step 4: Run → passes.**
- [ ] **Step 5: Commit** (the partial + test) — branch-verified.

---

### Task 3: Validation + submission — route date fields through the handler

**Files:**
- Modify: `app/Services/Forms/FormValidationRuleBuilder.php` (DATE case ~104-106)
- Modify: `app/Services/Forms/FormSubmissionService.php` (the `submit()` answer-assembly loop ~40-50)
- Test: `tests/Feature/Forms/FormSubmissionCalendarTest.php`

**Behavior:** A date field's incoming `answers[key]` is now an ARRAY (`{calendar,date,bs:{y,m,d}}`). Validation must accept the array; the handler does the real validation; required-empty and handler errors surface as validation errors on `answers.{key}`.

- [ ] **Step 1: Failing tests** — `FormSubmissionCalendarTest` (call `FormSubmissionService::submit()` or POST the public route):
  - BS submit (`answers[dob] = ['calendar'=>'bs','bs'=>['y'=>2081,'m'=>6,'d'=>19]]`, field allows `['bs']`) → stored `answers['dob']` = the AD `Y-m-d` (compute via `NepaliCalendar::toAd` in the test) and `answers['dob__bs'] = ['y'=>2081,'m'=>6,'d'=>19]`.
  - AD submit (`['calendar'=>'ad','date'=>'2024-10-05']`, allows `['ad']`) → `answers['dob']='2024-10-05'`, no `dob__bs`.
  - Disallowed calendar (BS submit to an `['ad']` field) → validation error on `answers.dob`.
  - Required empty (required date field, empty parts) → validation error.
- [ ] **Step 2: Run → fails.**
- [ ] **Step 3: Implement.**
  - `FormValidationRuleBuilder` DATE case: replace `'date'` with accepting the composite shape — set the field's rule to `['nullable','array']` (the handler validates contents). If the field `is_required`, still mark required at the array level (`['required','array']`) but real completeness is enforced in the service (an array with empty parts must error).
  - `FormSubmissionService::submit()` loop: for `$field->type === FieldType::DATE`:
    ```php
    $cfg = \App\Support\Forms\DateFieldCalendarConfig::fromSettings();
    $allowed = $field->settings_json['allowed_calendars'] ?? null;
    $result = app(\App\Support\Forms\DateFieldSubmissionHandler::class)
        ->process($field->key, (array) $allowed, $cfg->defaultCalendar, (array) ($input[$field->key] ?? []));
    if ($result['error'] !== null) {
        throw \Illuminate\Validation\ValidationException::withMessages(['answers.'.$field->key => $result['error']]);
    }
    if ($field->is_required && ($result['values'][$field->key] ?? null) === null) {
        throw \Illuminate\Validation\ValidationException::withMessages(['answers.'.$field->key => __('validation.required', ['attribute' => $field->key])]);
    }
    $answers = array_merge($answers, $result['values']); // merges key + key__bs
    continue;
    ```
    (Non-date fields keep the existing `valueFor()` path.)
- [ ] **Step 4: Run → passes.**
- [ ] **Step 5: Commit** (the two services + test) — branch-verified.

---

### Task 4: Admin redisplay — show the stored date in submissions

**Files:**
- Modify: `app/Support/Forms/AnswerRenderer.php` (`toText()` match + a `dateText()` helper)
- Test: extend an `AnswerRenderer` unit test (or add `tests/Unit/Support/Forms/AnswerRendererDateTest.php`)

**Behavior:** Render a date answer as the canonical AD `Y-m-d`. (BS-styled redisplay reading the `__bs` sibling requires the full answers map, which `toText(field,value)` doesn't receive — note as a follow-up; AD display is correct and sufficient now.)

- [ ] **Step 1: Failing test** — `toText()` on a `date` field with value `'2024-10-05'` returns `'2024-10-05'`; blank → the EMPTY marker.
- [ ] **Step 2: Run → fails.**
- [ ] **Step 3: Implement** — add `FieldType::DATE => $this->dateText($field, $value, $locale)` before the `default`, with:
  ```php
  private function dateText(FormField $field, mixed $value, string $locale): string
  {
      return $this->isBlank($value) ? self::EMPTY : (string) $value;
  }
  ```
- [ ] **Step 4: Run → passes.**
- [ ] **Step 5: Commit** (renderer + test) — branch-verified.

---

### Task 5: Real-browser smoke (the deferred Task-5 interactive verification)

**This is a manual/Playwright verification task, no commit unless a bug fix is needed.**

- [ ] Serve the worktree app against a local tenant (per `reference_run_tenant_site_locally`) OR use the existing local tenant. Create a form with a date field set to `allowed_calendars=['ad','bs']`, publish it.
- [ ] Load the public form in a real browser (Playwright/Chrome DevTools MCP). Verify: (a) the BS/AD toggle switches groups; (b) changing BS year/month reprunes the day options to the real month length (e.g. a 32-day month shows 32); (c) AD month change reprunes (Feb = 28/29); (d) submit a BS date → the saved submission shows the canonical AD plus the `__bs` sibling (check via tinker/DB).
- [ ] If any interactive bug surfaces, fix in the shared widget (`resources/js/composite-date.js` / `composite-date.blade.php`), re-run `npm run build`, commit, and note it.
- [ ] Record the smoke result (pass + screenshots, or the fix) in the report.

---

## Definition of Done (Plan 2a)
- All feature/unit tests green; `php artisan test tests/Feature/Admin/Forms tests/Feature/Forms tests/Unit/Support/Forms` passes.
- Real-browser smoke passes (toggle + day-pruning + BS submit → canonical AD + `__bs` stored).
- A Form Builder date field can be AD / BS / both; public form renders the composite; submission canonicalizes correctly. Zero regression to existing Form Builder text/select/etc. fields.
- Pattern proven end-to-end → ready to extend the widget for Livewire (Plan 2b–2d).
