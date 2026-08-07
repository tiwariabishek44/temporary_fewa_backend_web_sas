# BS/AD Calendar Date Fields — Platform-Wide Design

- **Date:** 2026-06-20
- **Status:** Approved (brainstorming) — ready for implementation plan
- **Scope:** All custom-field/form builders (web ×4 + mobile ×5 apps) + API
- **Execution:** One spec, parallel subagent workstreams (shared core is the single blocking dependency)

---

## 1. Problem & Goal

Every custom-field/form builder in the platform renders a `date` field as a single native
`<input type="date">`, which is Gregorian-only (AD) and offers no Bikram Sambat (BS / Nepali
calendar) option. Nepali organizations routinely capture dates in BS (date of birth, license
issue dates, etc.).

**Goal:** When an admin adds a **date** field in any builder, they can choose which
calendar(s) the field accepts — **AD, BS, or both** — and the field renders as **separate
day / month / year dropdowns**. BS input is converted and stored canonically as AD while the
exact BS the user entered is preserved losslessly. A tenant-level master configuration sets
defaults and governs how "both" fields render.

---

## 2. Locked Decisions (from brainstorming)

| # | Decision |
|---|----------|
| D1 | **All builders** get the capability: Form Builder, Services Custom Fields, Professionals fields, Registration fields (web) + the 5 Flutter apps. **Everything in one spec.** |
| D2 | **Two-level control:** a **tenant master default calendar** + a **per-field multi-select** of allowed calendars (AD / BS / both). |
| D3 | **Both AD and BS render as separate day / month / year dropdowns** (a single composite widget), replacing the native picker platform-wide. |
| D4 | **Storage = canonical AD + raw BS sibling.** The value slot always holds the canonical AD `YYYY-MM-DD`; when BS was entered, the raw BS triplet is stored in companion key `<key>__bs`. |
| D5 | **"Both"-field render behavior is set by tenant config** (`toggle` vs `side_by_side`); the tenant master default also seeds the initial calendar. |
| D6 | **Execution is parallel subagents.** Shared core ships first (everyone depends on it); builder adapters then fan out concurrently. |

---

## 3. Architecture: shared core + thin adapters

The platform already owns the expensive parts: web has `proshore/nepali-date-converter`
wrapped in `app/Support/Calendar/AdBsConverter.php` (`getAdDateByBsDate`, `getBsDateByAdDate`,
`toAD`, `getNepaliNumber`, `bsMonths`, month-length table, `NepaliDateValidator`); every Flutter
app ships `nepali_utils: ^3.0.8`. Both are currently used for **display only**. This design wires
that existing machinery into the **input + submission** pipeline once, then reuses it everywhere.

```
                    ┌─────────────────────────────────────────────┐
                    │            SHARED CORE (web)                 │
                    │  CalendarSystem constants                    │
                    │  NepaliCalendar service (wraps AdBsConverter)│
                    │  Composite date widget (Blade + vanilla JS)  │
                    │  Server-injected BS calendar JSON            │
                    │  DateFieldSubmissionHandler (validate+canon.)│
                    └───────────────┬──────────────────────────────┘
                                    │ (depended on by)
   ┌───────────────┬───────────────┼───────────────┬───────────────┐
   ▼               ▼               ▼               ▼               ▼
Form Builder   Services        Professionals   Registration    API resources
(form_fields)  (svc field defs)(prof field defs)(reg fields)   (mobile feed)
   │               │               │               │               │
   └───────────────┴───────────────┴───────────────┴───────────────┘
                                    ▼
                         MOBILE (Flutter ×5): BsAdDateField widget
                         wired into each app's dynamic-field renderer
```

Each builder adapter is the **same four small changes**: (1) persist `allowed_calendars` on the
date field definition, (2) show the "Calendar" multi-select in admin when `type = date`,
(3) render via the composite widget, (4) route submit/validate through the shared handler.
Mobile-fed builders also serialize the calendar config in their API resource.

---

## 4. Tenant master configuration

Stored via the `AppSetting` / `Settings` facade. **Write** through
`AppSetting::query()->updateOrCreate(['key'=>...],['value_string'=>...])` + `Settings::flushCache()`
(there is no `Settings::set()`); **read** via `Settings::get()` (cached). See
`reference_settings_api`.

| Key | Values | Default | Purpose |
|-----|--------|---------|---------|
| `date_fields.default_calendar` | `ad` \| `bs` | `ad` | Default calendar for new date fields, and the initial calendar for "both" fields and empty values. |
| `date_fields.both_render_mode` | `toggle` \| `side_by_side` | `toggle` | How a field that allows **both** calendars renders to the end user (D5). |

Surfaced in the tenant/superadmin settings UI (a small "Date & Calendar" settings group). AD year
range for the AD dropdowns defaults to `1900 .. currentYear+10`; BS year range comes from the
proshore calendar table. (A future enhancement could make AD range configurable; not in this round.)

---

## 5. Per-field schema: `allowed_calendars`

Each **date** field definition gains `allowed_calendars` — a JSON array, edited in admin as a
**multi-select of [AD, BS]**:

| Stored value | Meaning |
|--------------|---------|
| `["ad"]` | AD only |
| `["bs"]` | BS only |
| `["ad","bs"]` | Both — end user chooses (render per `both_render_mode`) |
| `null` / `[]` | Inherit `date_fields.default_calendar` |

Per-builder storage (use the existing per-builder convention rather than forcing uniformity):

| Builder | Table | Where `allowed_calendars` lives |
|---------|-------|---------------------------------|
| Form Builder | `form_fields` | inside existing `settings_json` (e.g. `settings_json.allowed_calendars`) — mirrors how `file`/`location` extras are stored |
| Services | `service_field_definitions` | **new** nullable `allowed_calendars` JSON column |
| Professionals | `professional_field_definitions` | **new** nullable `allowed_calendars` JSON column |
| Registration | `registration_fields` | inside existing `options` JSON (`options.allowed_calendars`) — model already casts `options => array` |

All new columns are nullable (inherit default), so **existing date fields are unaffected** and
migrations are additive/reversible. Each migration must implement a real `down()`.

---

## 6. Shared core components (web)

All under `app/Support/Calendar/` and `app/Support/Forms/`.

### 6.1 `CalendarSystem` (constants)
`app/Support/Forms/CalendarSystem.php` — `AD = 'ad'`, `BS = 'bs'`, `ALL = ['ad','bs']`, plus a
helper to normalize an `allowed_calendars` array against the tenant default.

### 6.2 `NepaliCalendar` service
`app/Support/Calendar/NepaliCalendar.php` — wraps `AdBsConverter`/proshore to expose exactly what
UI + validation need:
- `yearRange(): array` → `[minBsYear, maxBsYear]` (from the package calendar table).
- `months(string $locale): array` → 12 BS month names (`en` transliterated + `ne` Devanagari).
- `daysInMonth(int $bsYear, int $bsMonth): int`.
- `toAd(int $y, int $m, int $d): ?CarbonImmutable` and `toBs(CarbonInterface): array`.
- `isValid(int $y, int $m, int $d): bool` (reuses the package `NepaliDateValidator` + range).
- `calendarDataForJs(): array` → `{ minYear, maxYear, monthsEn[], monthsNe[], monthDays[year][month] }`
  used to render the client JSON blob (§6.4).

`AdBsConverter` gains the thin wrappers it lacks (`yearRange`, `daysInMonth`, `months`, `isValid`)
by reading the package's calendar-data array; no new dependency.

### 6.3 Composite date widget (Blade + vanilla JS)
- Blade partial `resources/views/components/forms/composite-date.blade.php` rendering **year /
  month / day `<select>`s** plus a hidden canonical input. Reused by every builder's public render.
- **Vanilla JS** (`resources/js/composite-date.js`, bundled into `app.js`) — **no Alpine**, because
  public pages load only `@vite('app.js')` (Alpine ships with Livewire = admin only; see
  `reference_public_pages_no_alpine`). On year+month change it recomputes valid **day** options:
  for BS from the injected calendar table, for AD from Gregorian rules (leap years).
- **BS** selects show Nepali month names and may render Devanagari numerals; underlying option
  `value`s stay numeric for submission.
- **Both** fields render per `both_render_mode`:
  - `toggle`: one set of dropdowns with a BS⇄AD switch, initialized to the tenant default (or to
    the calendar the saved value used).
  - `side_by_side`: BS dropdowns and AD dropdowns shown together; editing one auto-fills the other
    via the injected conversion data.

### 6.4 Server-injected BS calendar JSON (single source of truth)
When a rendered page contains ≥1 BS-capable date field, inject **once** (`@once`) a
`<script type="application/json" id="bs-calendar-data">…</script>` produced by
`NepaliCalendar::calendarDataForJs()`. The JS reads it — so the BS month-length table is authored
only in the PHP package, never duplicated/drifting in JS.

### 6.5 `DateFieldSubmissionHandler`
`app/Support/Forms/DateFieldSubmissionHandler.php` — the one place every builder canonicalizes a
submitted date.
- **Input:** the field's `allowed_calendars` (+ tenant default), the submitted calendar choice, and
  the raw value (AD ISO string **or** a BS `{y,m,d}` triplet).
- **Validate:** AD → Laravel `date`; BS → `NepaliCalendar::isValid` + year range; reject a calendar
  the field doesn't allow.
- **Output:** `['<key>' => '<AD YYYY-MM-DD>', '<key>__bs' => ['y'=>..,'m'=>..,'d'=>..] | absent]`.
  AD-only entries produce no `__bs`. Empty/optional values produce nulls.

---

## 7. Admin builder UI (per builder)

When `type === 'date'`, show a **"Calendar" multi-select** (checkboxes AD / BS) bound to
`allowed_calendars`. Use tenant **design tokens** (text-text, border-border, bg-brand-primary,
sharp edges, no `dark:` — see `feedback_tenant_admin_design_tokens`). Touch points:

| Builder | Component | View |
|---------|-----------|------|
| Form Builder | `app/Livewire/Admin/Forms/FormBuilder.php` | its field-editor blade |
| Services | `app/Livewire/Admin/Services/CustomFieldsPage.php` | `resources/views/livewire/admin/services/custom-fields-page.blade.php` |
| Professionals | Professionals field-definition manager (per category) | its blade |
| Registration | Registration field admin | its blade |

Validation rule added to each component's `rules()`: `allowed_calendars` is `nullable|array`, each
entry `in:ad,bs`.

---

## 8. Validation, storage & redisplay

### 8.1 Submission path (per builder)
Each builder's submit/coerce path delegates date fields to `DateFieldSubmissionHandler`. Value
containers (JSON maps keyed by field key) receive the canonical AD string plus the optional
`<key>__bs` sibling:

| Builder | Value container |
|---------|-----------------|
| Form Builder | `form_submissions.answers` (JSON map) |
| Services | `services.custom_fields` (JSON map; cast `JsonArrayPreserveFloat`) |
| Professionals | professional record `custom_fields` (JSON map) |
| Registration | **VERIFY** during implementation — registration values may land in a JSON bag and/or dedicated user columns. For a JSON bag, use the `<key>__bs` sibling convention. For a dedicated date column, store the raw BS in a parallel JSON/`*_bs` companion. Confirm exact storage before wiring. |

Existing date validators (`ServiceFieldValidator` `'date' => ['date']`,
`FormValidationRuleBuilder` `FieldType::DATE => 'date'`) remain for AD and are augmented for BS via
the handler.

### 8.2 Redisplay
- The value slot is always canonical AD → existing readers/sorts/exports keep working unchanged.
- For BS display, prefer the stored raw `<key>__bs` (lossless, no re-conversion drift); fall back to
  converting the AD via `NepaliCalendar::toBs` if `__bs` is absent.
- For a **both** field, `__bs` presence selects the initial calendar on redisplay; otherwise the
  tenant default.

### 8.3 Backward compatibility
- AD-only fields keep storing a bare AD ISO string (no `__bs`); zero change for existing data/readers.
- Switching all date inputs to the composite widget does **not** change stored shape for AD.
- **Grep all consumers** of each date field's stored value before changing its read path (companion
  keys and any object-shape assumptions) — same discipline as `feedback_relation_delete_grep_consumers`.

---

## 9. Mobile (Flutter ×5) + API

Apps: `ncda`, `namf`, `fewaoms_saas_clients_janauttahan`, `fewaoms_saas_clients_sanakishan`,
`fewaoms-demo` (all under `fewaoms_clients_apps/`).

### 9.1 API
- Field-definition resources (e.g. `BusinessFieldDefinitionResource`, professional + registration
  field serializers) add `allowed_calendars`, and the response/config carries the tenant
  `default_calendar` + `both_render_mode`.
- Submission endpoints accept either an AD ISO date (`calendar=ad`) or a BS `{y,m,d}` triplet
  (`calendar=bs`); the **server `DateFieldSubmissionHandler` is the single canonical converter**
  (avoids client/server BS-table divergence). Server stores canonical AD + `__bs`.
- **API-tester sync is non-negotiable:** any `/api/v1/*` request/response schema change updates
  `database/seeders/ApiEndpointDescriptionsSeeder.php` in the same commit (`feedback_api_tester_sync`,
  web CLAUDE.md). New routes (if any) likewise.

### 9.2 Flutter widget
- Shared `BsAdDateField` (3 dropdowns) using `nepali_utils` (`NepaliDateTime`, month names,
  days-in-month). Reference: `ncda/.../pharmacy_dda/.../dda_renewal_date.dart` (BS format/convert).
- Field schema model gains `allowedCalendars` (+ resolved `calendarSystem`); parsed from the API.
- Wired into each app's dynamic-field renderer (e.g.
  `ncda/lib/features/membership_application/view/widgets/dynamic_field.dart`) — replace the single
  `showDatePicker` path with the calendar-aware widget.
- "Both" honors `both_render_mode` (toggle / side-by-side) to mirror web.
- Display of existing values uses stored raw BS when present, else converts AD→BS.

---

## 10. Edge cases

- **BS year out of supported range** → validation error with a clear bilingual message; bound the
  year dropdown to `NepaliCalendar::yearRange()`.
- **Day overflow on month/year change** (e.g. day 32 then switching to a 30-day month) → JS clamps
  the day select to the new month's max; server re-validates.
- **Field switched AD→BS (or allowed-set narrowed) after values exist** → old AD values still render
  (convert to BS for display if needed); do not retro-mutate stored data.
- **Required vs optional** → an empty composite (no parts chosen) is "empty"; required fields error.
- **Locale** → month names and numerals follow request locale (`?lang=ne` / app locale); values are
  always numeric.
- **Timezone** → dates are calendar dates (no time); store as plain `YYYY-MM-DD`, never a tz-shifted
  datetime (avoids the Kathmandu UTC+5:45 shift noted in `feedback_datetime_local_kathmandu`).

---

## 11. Testing strategy

- **Unit** — `NepaliCalendar`: AD↔BS round-trips against known goldens; `daysInMonth` for short/long
  months; `isValid` accept/reject; year-range bounds; `DateFieldSubmissionHandler` (AD passthrough,
  BS→AD + `__bs`, disallowed-calendar rejection, empty/optional).
- **Feature (per builder)** — admin saves `allowed_calendars`; submit BS → stored canonical AD +
  `__bs`; submit AD → bare AD; "both" field exercises each calendar; tenant default inheritance when
  `allowed_calendars` empty.
- **Browser smoke** — render a public form with AD-only, BS-only, and both fields; verify day options
  recompute and the toggle/side-by-side behavior. Livewire fragment tests can't cover public JS
  widgets (`reference_livewire_fullpage_testing_gap`, `reference_public_pages_no_alpine`) — verify in
  a real browser.
- **Mobile** — widget test for `BsAdDateField` (BS day-count, toggle); one app end-to-end submit.

---

## 12. Parallel execution plan (subagent workstreams)

**Wave 0 (blocking dependency) — Shared core (web):** §6 components + tenant config (§4) + the
`allowed_calendars` convention (§5). One implementer + one reviewer. Nothing else starts wiring its
render/submit path until the composite widget + handler exist (the migrations per builder can be
authored in parallel since they're independent).

**Wave 1 (parallel) — Web builder adapters:** four concurrent workstreams — Form Builder, Services,
Professionals, Registration — each doing its migration + admin multi-select + composite render +
handler wiring + tests. Independent files; minimal collision risk (verify with explicit-path staging,
`feedback_parallel_branch_commit_hygiene`).

**Wave 2 (parallel) — API + Mobile:** API resource/serializer changes + API-tester sync, then the
shared `BsAdDateField` replicated across the 5 apps' dynamic renderers. Mobile depends on the API
shape from Wave 2's API step.

A tracking/coordination agent runs once >2 workstreams are concurrent (web CLAUDE.md).

---

## 13. Out of scope / follow-ups

- Configurable AD year range per tenant (fixed default this round).
- Retroactive backfill of `__bs` for historical AD values (not needed; convert-on-display covers it).
- Additional calendars beyond AD/BS (the array schema leaves room, but only AD/BS implemented).
- Time-of-day / datetime fields (this is date-only).

---

## 14. Key file references (from codebase research)

- Field types: `app/Support/Forms/FieldType.php`
- Converter: `app/Support/Calendar/AdBsConverter.php` (+ `vendor/proshore/nepali-date-converter`)
- Form Builder: `app/Livewire/Admin/Forms/FormBuilder.php`; public `resources/views/public/forms/`
  (`show.blade.php`, `partials/field-date.blade.php`); `app/Services/Forms/FormValidationRuleBuilder.php`;
  `form_fields` migration `2026_06_10_120001_create_form_fields_table.php` (has `settings_json`)
- Services: `app/Models/ServiceFieldDefinition.php`; `app/Livewire/Admin/Services/CustomFieldsPage.php`;
  `app/Services/Services/ServiceFieldValidator.php` + `ServiceService.php` (coerce)
- Professionals: `app/Models/ProfessionalFieldDefinition.php`;
  migration `2026_05_15_000003_create_professional_field_definitions_table.php`
- Registration: `app/Models/RegistrationField.php`;
  migration `2026_04_01_130000_create_registration_fields_table.php`
- API resource pattern: `app/Http/Resources/BusinessFieldDefinitionResource.php`
- Mobile: `fewaoms_clients_apps/<app>/`; `nepali_utils: ^3.0.8`;
  `ncda/.../membership_application/view/widgets/dynamic_field.dart`;
  `ncda/.../pharmacy_dda/.../dda_renewal_date.dart` (BS format reference)
- Prior art: `web/docs/superpowers/specs/2026-06-10-form-generator-design.md`
