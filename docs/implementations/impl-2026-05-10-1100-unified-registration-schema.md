# Unified Registration Schema — Implementation

Shipped 2026-05-10. Original report: admin "Create Member" form ignored configured documents.

## Root cause

`MembershipTypeDocumentRequirement.requirement` only accepted `required|optional` — no way to suppress a document per membership type. `RequirementService::activeRequirementsForMembershipType` filtered only on `DocumentType.is_active` (a global toggle). Result: every globally-active document was asked for every membership type, regardless of settings.

The same gap manifested on user-side `ProfileCompletion` and the Flutter API (`ProfileCompletionController`), since all three consumers shared the same service method.

## What shipped

### 1. Hidden state for documents (Phase A — fixes the original bug)

- Migration `2026_05_10_120000_widen_membership_type_document_requirement_column.php` widens enum → `varchar(20)`
- `MembershipTypeDocumentRequirement::HIDDEN` constant + `REQUIREMENTS` array
- `RequirementService::activeRequirementsForMembershipType` now also filters out `hidden`
- `DocumentManagement` Livewire validates `Rule::in(['required','optional','hidden'])`
- Settings UI gets a third radio "Don't ask"
- Translations: `settings.documents.requirement.hidden` (en + ne)

### 2. Manifest config (Phase B)

`config/registration_schema.php` is the canonical source for seeded fields + documents. `RegistrationFieldSeeder` and `DocumentTypeSeeder` both read from it. Both are idempotent (firstOrCreate / updateOrCreate) so admin-edited values are preserved across re-seeds.

### 3. Location field type (Phase C)

- `RegistrationField::TYPE_LOCATION = 'location'` plus `LOCATION_LEVEL_*` constants
- `options.level` config: `province | district | local_level`
- `RegistrationField::isLocation()` and `locationLevel()` helpers
- `RegistrationFieldService::rulesForLocationField` validates submitted IDs and parent-child consistency via `exists:` rules
- `RegistrationFieldService::validateFieldValues` branches on field type to emit per-key validation rules for location

### 4. Settings UI (Phase C continued)

- `RegistrationFieldManagement::validateField` branches on field_type:
  - select/radio/checkbox → `options` required, ≥1 entry, each with value+label_en
  - location → `options.level` from allowed list
  - others → no options validation
- `mapFieldPayload` preserves `{level: ...}` shape for location, vs array of `{value, label_en, label_ne}` for option-bearing types
- `updatedNewFieldFieldType` and `updatedFields` listeners reseed `options` when field_type changes
- View renders a level picker for location (province / district / local_level) and the existing option editor for select/radio/checkbox
- `wire:model.live` on the field_type select so type-switching is reactive

### 5. Form rendering for location (Phase D)

- New Blade component `<x-registration.location-field>` at `resources/views/components/registration/location-field.blade.php`
  - 1–3 cascading selects keyed off configured level
  - Loads provinces, then districts (filtered by selected province), then local levels (filtered by selected district)
  - `wire:model.live` on parent levels so child selects refresh on change
- Used in both:
  - Admin `member-create.blade.php` (in the dynamic field switch)
  - User `profile-completion.blade.php` (in the dynamic field switch)
- `MemberCreate::loadRegistrationFields` and `ProfileCompletion::loadFieldsForType` initialize `fieldValues[<code>]` as `['province_id' => null, 'district_id' => null, 'local_level_id' => null]` for location fields
- Submitted location values stored as JSON in `MembershipRequestFieldValue.value` via existing `is_array($value) ? json_encode(...)` path
- Flutter API `ProfileCompletionController::schema` automatically exposes the new `field_type=location` rows with their `options.level` — no controller changes needed; cascading selects already supported via existing `LocationController` (`/api/v1/locations/provinces`, etc.)

### 6. Polish (Phase E)

- Removed seeded `phone` registration field from manifest. Phone is now collected exactly once: at the public registration step (admin) or the OTP step (user). No more duplicate prompt.
- `options.required` validator now correctly enforces ≥1 option for select/radio/checkbox (previous `required_with:options` was a no-op when options array was empty)

## Tests

- `tests/Unit/Services/Documents/RequirementServiceHiddenTest.php` — 2 tests
  - hidden documents are excluded from active requirements
  - inactive document types remain filtered alongside hidden
- `tests/Unit/Services/Registration/RegistrationFieldServiceLocationTest.php` — 4 tests
  - location field with district level validates required ids
  - location field rejects missing required district
  - location field with local level requires local level id
  - location field rejects unknown province
- Existing `MemberCreateTest` and `AdminDocumentManagementTest` continue to pass

## Files changed

```
A web/database/migrations/tenant/2026_05_10_120000_widen_membership_type_document_requirement_column.php
A web/config/registration_schema.php
A web/resources/views/components/registration/location-field.blade.php
A web/tests/Unit/Services/Documents/RequirementServiceHiddenTest.php
A web/tests/Unit/Services/Registration/RegistrationFieldServiceLocationTest.php
M web/app/Models/MembershipTypeDocumentRequirement.php
M web/app/Models/RegistrationField.php
M web/app/Services/Documents/RequirementService.php
M web/app/Services/Registration/RegistrationFieldService.php
M web/app/Livewire/Admin/Settings/DocumentManagement.php
M web/app/Livewire/Admin/Settings/RegistrationFieldManagement.php
M web/app/Livewire/Admin/Membership/MemberCreate.php
M web/app/Livewire/User/ProfileCompletion.php
M web/database/seeders/RegistrationFieldSeeder.php
M web/database/seeders/DocumentTypeSeeder.php
M web/resources/views/livewire/admin/settings/document-management.blade.php
M web/resources/views/livewire/admin/settings/registration-field-management.blade.php
M web/resources/views/livewire/admin/membership/member-create.blade.php
M web/resources/views/livewire/user/profile-completion.blade.php
M web/lang/en/settings.php
M web/lang/ne/settings.php
```

## Deployment notes

- Tenant migration is additive and reversible. The `down()` first converts any `hidden` rows back to `optional` before re-narrowing the enum.
- No data migration is required for existing tenants — seeded canonical rows already exist; the manifest just consolidates their definition.
- For existing tenants that have a `phone` registration field row in DB, that row is left in place (the manifest no longer seeds it on fresh installs, but existing rows are not removed). Admins can deactivate it via the settings UI if they want to suppress the duplicate prompt.

## Design rationale

The data model now expresses three orthogonal axes for any field/document:

1. **Existence** (`registration_fields.is_active` / `document_types.is_active`) — global on/off
2. **Per-type requirement** (`*_requirements.requirement`) — required / optional / hidden
3. **Configuration** (`registration_fields.options`) — type-specific config (option list, location level)

Both forms (admin + user) and the Flutter API consume the same `activeFieldsForMembershipType` + `activeRequirementsForMembershipType` services. Adding a new field is now a single config edit; toggling visibility per membership type is a single radio click.
