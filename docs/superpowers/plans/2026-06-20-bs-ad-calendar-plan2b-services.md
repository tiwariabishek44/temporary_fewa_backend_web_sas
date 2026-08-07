# BS/AD Calendar — Plan 2b: Services (first Livewire builder)

> REQUIRED SUB-SKILL: superpowers:subagent-driven-development. Wires the shared core + the new **Livewire widget mode** into the Services custom-fields builder. Services edits via the `ServiceForm` Livewire component (`wire:model`), so this is the first use of `<x-forms.composite-date :wire-model="...">`. Its browser smoke is the TRUE verification of the widget's Alpine day-options fix.

**Branch:** `feature/bs-ad-calendar-date-fields`. **Worktree:** `web/.worktrees/feature-bs-ad-calendar-date-fields`.

## Global Constraints
- Lowercase `ad`/`bs`. Reuse shared core unchanged: `<x-forms.composite-date>` (now supports `:wire-model="'<prop>.<key>'"` → inline Alpine + `$wire.entangle`, structured value `{calendar,date,bs:{y,m,d}}`), `DateFieldSubmissionHandler::process($key,$allowed,$default,$input)`, `CalendarSystem::normalize`, `DateFieldCalendarConfig::fromSettings()`.
- **Livewire builder pattern:** the entangled Livewire property holds the structured edit shape `{calendar,date,bs}` during the form's life. `mount()` transforms STORED values (canonical AD scalar in `custom_fields[key]` + `custom_fields[key.'__bs']` triplet) INTO that structured shape. `save()` runs each date field's structured value through `DateFieldSubmissionHandler` → stores canonical AD in `custom_fields[key]` + the `__bs` sibling.
- Migrations reversible (`down()`); tenant migration dir `database/migrations/tenant/`. Design tokens; bilingual.
- Commit discipline: branch-verified, explicit paths. Worktree test runner ready.

---

### Task 1: Migration + model — `allowed_calendars` on service field definitions

**Files:**
- Create: `database/migrations/tenant/<ts>_add_allowed_calendars_to_service_field_definitions_table.php`
- Modify: `app/Models/ServiceFieldDefinition.php` (`$fillable` + `$casts`)
- Test: `tests/Feature/Services/ServiceFieldDefinitionCalendarTest.php` (or a migration/cast unit test)

- [ ] Write a failing test asserting a `ServiceFieldDefinition` can persist + cast `allowed_calendars` as an array (`['ad','bs']`).
- [ ] Run → fails (column missing).
- [ ] Migration: `Schema::table('service_field_definitions', fn (Blueprint $t) => $t->json('allowed_calendars')->nullable()->after('options'));` with a matching `down()` dropping the column. Run it against the test DB (RefreshTwoDatabases migrates automatically, but confirm the column appears).
- [ ] Model: add `'allowed_calendars'` to `$fillable`; add `'allowed_calendars' => 'array'` to `$casts`.
- [ ] Run → passes.
- [ ] Commit (migration + model + test).

---

### Task 2: Admin — `allowed_calendars` multi-select in CustomFieldsPage

**Files:**
- Modify: `app/Livewire/Admin/Services/CustomFieldsPage.php` (form array ~22-28, `rules()` ~40-54, edit-load ~63-76, `save()` ~99-143, `resetForm()` ~270-279)
- Modify: `resources/views/livewire/admin/services/custom-fields-page.blade.php` (after the required checkbox, ~87)
- Test: extend a `CustomFieldsPage` Livewire test (grep `tests/` for an existing one to mirror auth/setup)

- [ ] Failing test: add a `date` field with `allowed_calendars=['ad','bs']` via the component → persists on the `ServiceFieldDefinition`; editing loads it; non-date field never persists it.
- [ ] Implement:
  - form array: add `'allowed_calendars' => []`.
  - `rules()`: `'form.allowed_calendars' => ['nullable','array']`, `'form.allowed_calendars.*' => ['string', Rule::in(CalendarSystem::ALL)]`.
  - edit-load: `'allowed_calendars' => $def->allowed_calendars ?? []`.
  - `save()` (both create + update): persist `'allowed_calendars' => ($this->form['type']==='date' ? ($this->form['allowed_calendars'] ?: null) : null)`.
  - `resetForm()`: `'allowed_calendars' => []`.
  - blade: an `@if ($form['type'] === 'date')` block with AD/BS checkboxes bound `wire:model="form.allowed_calendars"` (values `ad`/`bs`), design tokens, `@error`.
- [ ] Run → passes. Commit.

---

### Task 3: Value-entry (Livewire composite) + submission routing + validation + storage

**Files:**
- Modify: `app/Livewire/Admin/Services/ServiceForm.php` (mount transform; `render()` to pass calendar config; `save()`/persist path)
- Modify: `resources/views/livewire/admin/services/service-form.blade.php` (date `@case` ~67-71)
- Modify: `app/Services/Services/ServiceService.php` (`save()` coerce loop ~26-33 — route date fields through the handler)
- Modify: `app/Services/Services/ServiceFieldValidator.php` (date rule ~33 → permissive array; handler validates)
- Test: `tests/Feature/Services/ServiceFormCalendarTest.php`

**mount→structured→save pattern:**
- `ServiceForm::mount()` — after loading the service's stored `custom_fields`, for each date `ServiceFieldDefinition`, transform the editing buffer entry to the structured shape:
  ```php
  $bs = $stored[$def->key.'__bs'] ?? null;
  $this->custom_fields[$def->key] = [
      'calendar' => $bs ? 'bs' : ($cfg->defaultCalendar),
      'date' => is_string($stored[$def->key] ?? null) ? $stored[$def->key] : '',
      'bs' => $bs ?: ['y'=>'','m'=>'','d'=>''],
  ];
  ```
  (For create, seed an empty structured value.)
- Blade date case:
  ```blade
  @case('date')
      @php $allowed = \App\Support\Forms\CalendarSystem::normalize($def->allowed_calendars, $calendarConfig->defaultCalendar); @endphp
      <x-forms.composite-date
          :wire-model="'custom_fields.'.$def->key"
          :allowed="$allowed"
          :mode="$calendarConfig->bothRenderMode"
          :default="$calendarConfig->defaultCalendar"
          :required="$def->required"
          :locale="app()->getLocale()" />
      @break
  ```
  (`render()` passes `$calendarConfig = DateFieldCalendarConfig::fromSettings()`.)
- `save()` / `ServiceService::save()` — the persist path receives `custom_fields[key]` as the structured array for date fields. Route through the handler:
  ```php
  $defs = ServiceFieldDefinition::query()->get()->keyBy('key');
  $default = DateFieldCalendarConfig::fromSettings()->defaultCalendar;
  $handler = app(DateFieldSubmissionHandler::class);
  $clean = [];
  foreach (($input['custom_fields'] ?? []) as $key => $value) {
      if (! $defs->has($key)) continue;
      $def = $defs->get($key);
      if ($def->type === 'date') {
          $r = $handler->process($key, (array) ($def->allowed_calendars ?? []), $default, (array) $value);
          if ($r['error'] !== null) throw ValidationException::withMessages(["custom_fields.$key" => $r['error']]);
          if ($def->required && ($r['values'][$key] ?? null) === null) throw ValidationException::withMessages(["custom_fields.$key" => __('validation.required', ['attribute'=>$key])]);
          $clean = array_merge($clean, $r['values']);
      } else {
          $clean[$key] = $this->coerce($def->type, $value);
      }
  }
  $service->custom_fields = $clean;
  ```
- `ServiceFieldValidator`: change the `'date'` rule from `['date']` to `['nullable','array']` (the handler validates contents). Keep other types.

- [ ] Failing feature tests (drive `ServiceForm` via Livewire and/or `ServiceService::save()` directly): BS structured input → stored canonical AD + `__bs`; AD → AD, no sibling; disallowed calendar → error; required empty → error; non-date fields unaffected; edit round-trip (mount transforms stored AD→structured, save canonicalizes back).
- [ ] Implement. Run → green. Also run existing Services tests for no regression.
- [ ] Commit.

---

### Task 4: Browser smoke — Services form (TRUE verification of widget Livewire mode)

**Manual/Playwright; no commit unless a fix is needed.**
- [ ] Serve the worktree against a local tenant (`reference_run_tenant_site_locally`) with Services module enabled, OR use an existing local tenant. Create a Service custom field of type `date` with `allowed_calendars=['ad','bs']`.
- [ ] Open the Service create/edit form in a real browser. VERIFY (this is what the render test could NOT catch):
  - The BS day `<select>` actually POPULATES with options (1..month-length) — confirms the Alpine `x-for` array fix.
  - Changing BS year/month reprunes days; toggle swaps AD/BS; AD Feb shows 28/29.
  - Save a BS date → the stored `services.custom_fields` has canonical AD + `<key>__bs` (verify via tinker/DB).
  - Edit the saved service → the composite re-hydrates to the saved BS date (mount transform works).
- [ ] If the day selects are empty or entangle doesn't sync, capture the console error and report for a fix.
- [ ] Record result + screenshots in the report.

---

## DoD (Plan 2b)
- All Services + shared tests green; no regressions.
- Browser smoke PASS (BS day selects populate, toggle, save→AD+`__bs`, edit re-hydrate).
- Livewire widget mode proven end-to-end → Professionals (2c) + Registration (2d) follow the same pattern.
