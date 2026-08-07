# Restore "Membership Form Fields" to the Tenant Admin Settings Panel

**Date:** 2026-07-22
**Branch:** `feat/admin-membership-form-fields-restore`
**Status:** Design approved (full parity), pending implementation plan

## Problem

The tenant admin panel used to have a **"Membership Form Fields"** editor under
`Settings` — a manager for the custom fields shown on the membership
registration/application form. It was **deliberately removed on 2026-06-12** in
commit `7e28d1d5` (*"retire tenant-admin registration-fields/documents tabs
(moved to superadmin)"*), which deleted the `RegistrationFieldManagement`
Livewire component + view, dropped `registration-fields` from
`SettingsPage::ALLOWED_TABS`, and added a `RetiredFieldDocTabsTest` guard. The
feature was relocated to the **superadmin** `MemberTypesTab` (child of the Tenant
Detail page), where it is unreachable by tenant admins.

The user wants tenant admins to manage their own membership form fields again —
**full parity** with the pre-removal editor (create / edit / delete field
definitions **and** the per-member-type requirements matrix).

## Why not a straight `git revert`

Between the June 12 removal and today, `registration_fields` gained three
significant changes that the deleted editor predates:

- `94a5e44e` — **hybrid JSON i18n** conversion (labels are now multi-language
  JSON, not plain strings).
- `d58dc2eb` — added a **file** field type.
- `e0a4abd4` — closed a **cross-applicant file-field IDOR** (security).

Reverting the stale June-12 component would write plain strings into the JSON
i18n columns and reintroduce the pre-IDOR-fix behavior. **We port the current,
i18n-aware editor instead.**

## Approach

Build a fresh **tenant-scoped** Livewire component that mirrors the *current*
superadmin `MemberTypesTab` registration-field logic, routing all writes through
the existing single-writer service `RegistrationFieldService`. Keep it DRY —
prefer sharing logic through the service rather than copy-pasting from
`MemberTypesTab`; only duplicate view markup where a tenant-admin skin is needed.

The superadmin editor **stays** (it operates per-tenant on behalf of the
tenant). Both entry points write the same per-tenant `registration_fields` /
`membership_type_field_requirements` tables through the same service — no
conflict, just two doors to the same tenant-scoped data.

### Scope

- **In scope:** the `registration-fields` ("Membership Form Fields") tab only.
- **Out of scope:** the `documents` tab retired in the same commit stays retired.
- **No backend/data-model changes:** models, migrations, service, validator,
  renderer, seeder are all present and actively used by the live registration
  flow (`RegistrationWizard`, `MemberCreate`, API registration-schema, ID cards).
  This is purely re-surfacing an editor for data that already exists.

## Components & Changes

### New

1. **`app/Livewire/Admin/Settings/RegistrationFieldManagement.php`**
   Tenant-scoped Livewire component. Runs inside ambient tenant context (no
   `:tenant` prop — unlike the superadmin version). Full CRUD of field
   definitions + per-member-type requirements matrix. Ports the behavior of these
   `MemberTypesTab` methods, stripping the `$tenant` scoping and re-basing on the
   current tenant:
   - `loadRegistrationFields()`, `blankRegistrationField()`
   - `createRegistrationField()`, `updatedNewRegistrationFieldFieldType()`
   - `addRegistrationFieldOption()`, `removeRegistrationFieldOption()`
   - `toggleRegistrationField()` (per-type requirement toggle)
   - plus **edit** and **delete** of existing field definitions (full parity)
   All writes go through `RegistrationFieldService`; i18n label input/output uses
   the same hybrid-JSON handling the superadmin editor uses today.

2. **`resources/views/livewire/admin/settings/registration-field-management.blade.php`**
   View with the two sub-tabs the prior editor had — **"Field definitions"** and
   **"Requirements matrix"** (the orphaned lang block at `lang/en/settings.php`
   describes exactly these). Tenant-admin design tokens only: `text-text`,
   `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, **no
   `dark:`**.

### Modified

3. **`app/Livewire/Admin/Settings/SettingsPage.php`** — add `'registration-fields'`
   back into `ALLOWED_TABS` (line 17).

4. **`resources/views/livewire/admin/settings/settings-page.blade.php`** —
   - add `'registration-fields' => __('settings.page.tabs.registration_fields')`
     into the `$settingsTabs` strip, positioned **right after `membership`**
     (natural grouping);
   - add the `@elseif ($activeTab === 'registration-fields')` render arm that
     `@livewire`s the new component.
   The lang key `settings.page.tabs.registration_fields` ("Membership Form
   Fields") **already exists** in both `lang/en/settings.php` and
   `lang/ne/settings.php` — no new tab-label key needed.

5. **`lang/en/settings.php` + `lang/ne/settings.php`** — reuse the already-present
   orphaned strings (en `~216-284`, ne `~526`). Only add keys if the ported view
   references a string that doesn't already exist.

6. **`tests/Feature/Admin/Settings/RetiredFieldDocTabsTest.php`** — **split, don't
   delete.** Remove the `registration-fields` assertions (it is no longer
   retired); **keep** the `documents` retirement assertions intact.

### No change needed

- **`routes/tenant-web.php:771`** — the settings route's `{tab}` regex already
  still lists `registration-fields`, so the URL already routes; only
  `ALLOWED_TABS` was blocking it.
- **Gating** — the whole `/admin/settings` page is already behind
  `admin.permission:settings.manage`; the new tab inherits it. No new permission.
- **Mobile app / API registration-schema** — already read the same table.

## Testing

Per project hard-won testing lessons:

- **Drive through the component, not the DB.** Seeding `registration_fields` and
  re-reading it proves nothing (self-confirming). Tests must exercise the actual
  Livewire actions (`createRegistrationField`, edit, delete, `toggleRegistrationField`)
  and assert the resulting rows/requirements.
- **i18n round-trip:** create a field with a label, assert it persists as valid
  hybrid-JSON i18n (not a plain string) and renders back correctly.
- **Requirements matrix:** toggle a field required for member type A, assert only
  A's requirement row changes.
- **Permission gate:** an admin **with** `settings.manage` can load & mutate; an
  admin **without** it is blocked (negative control).
- **HTTP smoke:** `Livewire::test()` renders only the fragment and skips route
  middleware, so add an authenticated HTTP GET on
  `/admin/settings/registration-fields` asserting 200 + the tab renders (proves
  the `ALLOWED_TABS` gate + route + blade arm all line up).
- **Regression:** `RetiredFieldDocTabsTest` still passes for the `documents` tab.

## Delivery

Isolated worktree (`web/.worktrees/w-membership-form-fields`) on
`feat/admin-membership-form-fields-restore` → implement via subagent → adversarial
review + full suite green (own vendor + isolated test DB per worktree rules) →
PR → **merge/deploy gate: confirm with the user before anything reaches prod.**

## Risks / Notes

- **Governance reversal (intended):** this hands tenants the ability to
  create/delete their own registration fields, which was centralized to
  superadmin on purpose. Accepted by the user (full parity). Since these fields
  feed the mobile app, API, and ID cards, the implementer should preserve any
  validation the superadmin editor enforces (unique codes, safe field-type
  changes) so a tenant can't corrupt their own schema.
- **Two writers, one service:** both admin and superadmin editors must go through
  `RegistrationFieldService`; do not add a second write path.
