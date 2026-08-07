# Plan — Unified Registration Schema

Started: 2026-05-10

## Goal

One source of truth for the membership intake schema, consumed identically by:

1. Admin "Create Member" Livewire (`App\Livewire\Admin\Membership\MemberCreate`)
2. User-side ProfileCompletion Livewire (`App\Livewire\User\ProfileCompletion`)
3. Flutter API (`App\Http\Controllers\Api\V1\ProfileCompletionController` — schema + submit)

All three must agree on which fields/documents are asked for which membership type, what counts as required vs optional vs hidden, and how submitted values are validated and persisted.

## What changes

### Documents — add `hidden` state (mirror fields)

`MembershipTypeDocumentRequirement.requirement` currently `enum('required','optional')`. Widen to `string(20)` and add `MembershipTypeDocumentRequirement::HIDDEN = 'hidden'`. `RequirementService::activeRequirementsForMembershipType` filters out hidden, mirroring `RegistrationFieldService::activeFieldsForMembershipType`. Settings UI gets a third radio "Don't ask".

### `location` field type

New canonical `RegistrationField::TYPE_LOCATION = 'location'`. Stored via JSON `options` field, but for location the config is a level selector: `'level' => 'province' | 'district' | 'local_level'` (defaults to `district`). No per-option list; values come from the live Province/District/LocalLevel models.

Rendering (admin + user + Flutter):
- Cascading selects: Province → District → (optionally) LocalLevel
- Submitted value is a structured object: `{ province_id, district_id?, local_level_id? }` keyed under the field code

Validation: each ID must exist and belong to its parent. The configured level dictates which IDs are required.

API surface: `LocationController` already exposes `/provinces`, `/districts?province_id=`, `/local-levels?district_id=` — sufficient for the Flutter app.

### Single-source manifest

Extract the seeded canonical fields/documents from `RegistrationFieldSeeder`/`DocumentTypeSeeder` to `config/registration_schema.php`. Both seeders read the same file. Editing the manifest in one place propagates to fresh installs and re-seeds. Existing rows stay (firstOrCreate idempotent).

Manifest shape:

```php
return [
    'fields' => [
        ['code' => 'phone', 'field_type' => 'phone', 'label_en' => '...', ...],
        ['code' => 'address_location', 'field_type' => 'location', 'options' => ['level' => 'local_level'], ...],
        // ...
    ],
    'documents' => [
        ['code' => 'citizenship_copy', 'name_en' => '...', ...],
        // ...
    ],
    'default_requirement' => 'required',
];
```

### Hardcoded basics — admin only

`MemberCreate` keeps `name`, `email`, `phone`, `password`, `term_status`, `term_start`, `term_end` as hardcoded inputs (admin is creating User + Member in one step — the admin can't go through the public registration flow).

`ProfileCompletion` (web + Flutter API) does NOT ask name/email/password again — those came from public registration. Phone is special: it has its own OTP step in the user flow today; that stays. The seeded `phone` registration field is removed from the manifest because it duplicates the user-table `phone` column already collected in step 3 of ProfileCompletion. Net effect: user flow asks phone exactly once (the OTP step), basics are taken from `Auth::user()`, and the rest is the dynamic field/document matrix.

### Option editor — verified working, polished

The settings UI at [registration-field-management.blade.php:120-165](../../resources/views/livewire/admin/settings/registration-field-management.blade.php#L120-L165) already renders a value/label_en/label_ne editor with Add/Remove buttons for select/radio/checkbox. Polish only:

- Validation: require ≥ 1 option when type is select/radio/checkbox (currently `required_with` is misfiring)
- Order: add up/down reorder buttons (current behaviour is just append)
- For `location` type: hide the options editor and show a level picker (province / district / local_level)

### MemberCreate — kill the standalone documents bug

Once `RequirementService::activeRequirementsForMembershipType` filters hidden, the admin form auto-respects settings. No code change needed in MemberCreate beyond the new field-type rendering for `location`.

## File-level breakdown

### Migrations (new)

1. `tenant/2026_05_10_*_widen_doc_requirement_enum.php` — change `requirement` from enum to string(20). Backfill stays the same.
2. (no migration needed for `field_type` — column is already a string; only the model constant list expands)

### Models

- `MembershipTypeDocumentRequirement` — add constants `REQUIRED`, `OPTIONAL`, `HIDDEN`, `REQUIREMENTS`
- `RegistrationField` — add `TYPE_LOCATION` to `FIELD_TYPES`; add `isLocation()` helper

### Config

- `config/registration_schema.php` (new) — canonical fields + documents

### Services

- `App\Services\Documents\RequirementService::activeRequirementsForMembershipType` — exclude `hidden`
- `App\Services\Registration\RegistrationFieldService::rulesForFieldType` — handle `location`
- `App\Services\Registration\RegistrationFieldService::validateFieldValues` — accept structured location values
- New: `App\Services\Registration\LocationFieldResolver` — converts submitted IDs to display labels for admin views

### Settings Livewires

- `App\Livewire\Admin\Settings\DocumentManagement::saveRequirementMatrix` — accept `'hidden'`
- `App\Livewire\Admin\Settings\RegistrationFieldManagement` — branch on `field_type === 'location'` to show the level picker; persist `options.level`

### Settings views

- `resources/views/livewire/admin/settings/document-management.blade.php` — add 3rd radio "Don't ask"
- `resources/views/livewire/admin/settings/registration-field-management.blade.php` — conditional location-level UI

### Form Livewires + views (consumers)

- `App\Livewire\Admin\Membership\MemberCreate` — render `location` field type; documents auto-filter via service
- `resources/views/livewire/admin/membership/member-create.blade.php` — cascading selects for location
- `App\Livewire\User\ProfileCompletion` — same as above
- `resources/views/livewire/user/profile-completion.blade.php` — same

### API

- `App\Http\Controllers\Api\V1\ProfileCompletionController::schema` — output now includes `field_type === 'location'` rows with their `options.level`. Flutter consumes existing `LocationController` for cascading.
- `ProfileCompletionController::complete` — payload validation handled inside `RegistrationFieldService::validateFieldValues` (already integrated). No controller changes beyond doc.

### Seeders

- `database/seeders/RegistrationFieldSeeder` — read from `config/registration_schema.php`
- `database/seeders/DocumentTypeSeeder` — read from `config/registration_schema.php`
- Drop the seeded `phone` field (replaced by hardcoded user-flow phone step + admin hardcoded input)

### Tests

- `tests/Feature/Admin/MemberCreateHiddenDocumentsTest` — mark a doc `hidden` for a type → form does not render it
- `tests/Feature/User/ProfileCompletionHiddenDocumentsTest` — same for user flow
- `tests/Feature/Api/V1/ProfileCompletionSchemaTest` — schema endpoint excludes hidden
- `tests/Unit/Registration/LocationFieldValidationTest` — valid IDs, mismatched parent, missing required level
- `tests/Feature/Admin/MemberCreateLocationFieldTest` — cascading selects round-trip

## Phase order

Land in this sequence so each step is shippable on its own:

1. Schema migrations (doc requirement widening)
2. Service updates + DocumentManagement UI for hidden — **ship immediately, fixes the original bug**
3. Manifest config + seeder refactor (no behaviour change, just consolidation)
4. Location field type — model, service, validators
5. Settings UI for location level picker
6. MemberCreate + ProfileCompletion rendering
7. Polish: option editor reorder, ≥1 option validation
8. Tests + docs

Phases 1–2 alone resolve the user's reported issue. Phases 3–8 deliver the larger initiative.

## Open questions

None blocking. Defaults baked in:

- Location level default: `district` (most common case for Nepal-based orgs)
- Hidden naming in UI: "Don't ask" (matches user mental model better than "Hidden")
- Seeded `phone` field: removed from manifest (replaced by user-flow OTP step)
- Existing `MembershipRequestFieldValue.value` column is text — large enough to JSON-encode location dicts; no schema change

## Out of scope

- Reordering of fields beyond `order_override` (already exists)
- Allowing admins to add new field *types* (text/number/etc are code-defined; the registry of types belongs in code)
- Migration of historical field values (`MembershipRequestFieldValue` rows for the old `phone` field stay readable)
