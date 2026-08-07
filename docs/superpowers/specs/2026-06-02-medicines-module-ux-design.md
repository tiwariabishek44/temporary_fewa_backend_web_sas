# Medicines Module — Admin UX Overhaul + Quick-Add Flow (Design Brief)

**Date:** 2026-06-02
**Branch:** `feature/medicines-module-ux`  ·  **Worktree:** `web/.worktrees/feature-medicines-module-ux`
**Base:** `origin/main` @ 9a9e2e1

This is the single source of truth for every subagent on this effort (implementer, review, browser-preview, mobile-verify, github). Read it fully. **Reason about it — don't follow literally.** Verify the cited `file:line` against current code before editing (the map below is fresh from a research agent but confirm).

---

## 1. Goal & context

The Admin Medicines module (`/admin/medicines/{tab?}`, Livewire host `App\Livewire\Admin\Medicines\MedicinesPage`) has UX problems visible on the Overview tab:

1. **Duplicate tab navigation** — a top route-level tab bar AND a second in-page sub-nav row.
2. **Inconsistent header** — the "Medicines Module" title only renders on Overview; other tabs have no title; margins/separator/padding are inconsistent with other tenant-admin pages.
3. **Duplicate "Add new medicine" button** — one in the host shell, one inside the Medicines list. Keep only the top (shell) one.
4. **Create flow is heavy** — we want a fast quick-add: a **modal collecting only Name + Company**, which creates the medicine and drops the user on its detail/edit page to fill the rest.

Then: real-browser test the result (no duplicates, tabs/header/margins clean, add a medicine end-to-end) and verify the new medicine surfaces in the NCDA Flutter app.

## 2. Locked design decisions (approved by the user)

- **Quick-add = create immediately → details.** Modal submit creates the medicine record right away with just name + company; redirect to its detail/edit page (`MedicineForm` at `medicines/{id}/edit`) for everything else.
- **Company field = searchable typeahead of existing companies + inline "＋ Add new company"** (create a company without leaving the modal).
- **Scope = whole module shell.** Fix the tab/header/separator/margin issues once at the shared `MedicinesPage` host so ALL tabs become consistent — plus the modal add flow + duplicate-button fix on the Medicines list.
- **Draft model = nullable + draft.** To allow name+company-only creation, make the currently NOT-NULL "other" columns nullable and treat the new record as a **draft** that cannot leak to mobile/public until completed.

## 3. Code map (verify before editing — from research agent)

| Concern | File | Notes |
|---|---|---|
| Host shell + top tab bar | `resources/views/livewire/admin/medicines/medicines-page.blade.php` (~L4-62 tabs, L64 separator, L40-45 New-Medicine button) | Single source of nav. |
| Host component | `app/Livewire/Admin/Medicines/MedicinesPage.php` (`$tab` `#[Url]`, `switchTab()`) | Drives which sub-view renders. |
| **Duplicate** sub-nav | `resources/views/livewire/admin/medicines/landing.blade.php` (~L7-32) | DELETE this nav row + its duplicate "Medicines Module" title; keep its stat cards + recent-medicines table. |
| Medicines list | `app/Livewire/Admin/Medicines/MedicineTable.php` + `…/medicine-table.blade.php` (dup button ~L2-6) | Remove the table's own header/"New Medicine" button. |
| Detail/edit form | `app/Livewire/Admin/Medicines/MedicineForm.php` + `…/medicine-form.blade.php` | Create vs edit by `{id}` in `mount()`. Currently does NOT redirect after save — add redirect to list. |
| Model | `app/Models/Medicine.php` | fillable incl. name, slug, strength, description, form_id, pack_size_id, company_id, generic_id, is_active, sort_order. Slug auto from name. No status concept yet. |
| Migration (original) | `database/migrations/tenant/2026_05_15_120800_create_medicines_table.php` | strength/form_id/pack_size_id/company_id/generic_id currently NOT NULL. |
| Company | `app/Models/Company.php`, `app/Livewire/Admin/Medicines/CompanyForm.php` | fillable name, slug, country, is_active. |
| Reference shell (match this) | `resources/views/livewire/admin/membership/membership-page.blade.php` | Tab row `px-3 py-2`, `justify-between`, separator `border-t border-border`, invisible action-button placeholder to keep row height. |
| Reference modal pattern | `resources/views/livewire/admin/notes/note-page.blade.php` (~L138-156) | Vanilla hidden-class toggle modal; adapt for a Livewire create modal. |
| API list/search | `app/Http/Controllers/Api/V1/Medicines/MedicineController.php`, `routes/tenant-api.php` L488-500 | **MUST confirm it filters `is_active = true`** so drafts never reach the app. |
| Public frontend | `app/Http/Controllers/Frontend/MedicinesPageController.php` | Same: must not show drafts. |
| Mobile feature | `fewaoms_clients_apps/ncda/lib/features/medicine/` | List/detail/cubit consuming `/api/v1/medicines`. (Mobile-verify agent's territory.) |

## 4. Backend work

### 4a. Migration (new, tenant)
- New tenant migration making **`strength`, `generic_id`, `form_id`, `pack_size_id` nullable** on `medicines`. (`company_id` and `name` stay NOT NULL — they're collected in the modal.) Use `->change()`; ensure FK constraints survive (drop/re-add nullable FK if `change()` won't alter a constrained column cleanly — test it).
- **Regenerate `database/tenant-schema.sql` via `php artisan tenants:dump-schema`** (NEVER hand-edit it — hand-editing has broken new-tenant provisioning before). Include the regenerated schema in the commit.

### 4b. Draft semantics (defense in depth)
- New medicine from the modal is created with **`is_active = false`** (a draft).
- Add a clean way to tell a draft from a complete record — recommended: a `Medicine::isComplete()` accessor = `strength && generic_id && form_id && pack_size_id` all present. (No new column needed; derive it. If you find a column cleaner, justify it.)
- **Drafts must not leak.** Confirm the medicines API list/search/show AND the public frontend already filter `is_active = true`. If a filter is missing, add it. If you change any `/api/v1/*` endpoint's behavior/shape, update `ApiEndpointDescriptionsSeeder` in the same commit (API-tester sync rule). Adding an internal `is_active` filter to an existing endpoint that already returns only active records is a no-op; only touch the seeder if the documented behavior changes.
- `MedicineForm`'s strict validation stays `required` for all fields — so a draft can only be *completed/activated* once everything is filled. This is intentional: you cannot publish an incomplete medicine.

### 4c. Quick-create + inline company
- Add a quick-create modal owned by the host shell or the table (your call — keep it where the "New Medicine" button lives so one button toggles it). Collects **Name (required)** + **Company (required, searchable select of existing companies)** with an inline **"＋ Add new company"** affordance that creates a `Company` (name; default `is_active = true`) without leaving the modal and selects it.
- On submit: validate (name required, company required/exists), create the draft `Medicine` (name+company, slug from name, `is_active=false`), then **redirect to `route('admin.medicines.medicines.edit', $id)`**.
- Reuse a service (`MedicineService` / `CompanyService`) if the create path already lives there — don't duplicate creation logic.

## 5. Frontend / blade work

- **One header, one tab bar.** Hoist a single "Medicines Module" page header into the shell (above the card), visible on every tab. One `wire:click` tab bar. Keep/clean the `border-t border-border` separator. Match the **membership-page** shell for margins/padding (`space-y-6`, bordered card, `px-3 py-2` tab row, `justify-between`, invisible action-placeholder for row-height stability).
- **Remove** the duplicate nav + duplicate title from `landing.blade.php` (Overview keeps only stat cards + recent table).
- **Remove** the duplicate "New Medicine" button from `medicine-table.blade.php`; the shell button (now the modal trigger) is the only one.
- **Incomplete badge.** In the Medicines list, render an "Incomplete" / "Draft" badge on rows where `!isComplete()` (or `is_active=false`), using status tokens.
- **Design tokens only** — `text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, `status-*`; **sharp edges; NO `dark:` variants.** Match app-slider/notes/app-store/membership.

## 6. i18n (bilingual — mandatory)
All new UI strings (modal title, Name/Company labels, "Add new company", "Incomplete" badge, buttons, toasts) need keys in **both** `lang/en/medicines.php` and `lang/ne/medicines.php`. Reuse existing `medicines.*` keys where present (e.g. `medicines.new_medicine`).

## 7. Testing (this worktree is isolated — run tests here)

This worktree has its **own isolated `vendor`** (copied + `dump-autoload`'d to point at the worktree app) and a **dedicated test-DB pair** (`lak_130` / `lak_130_central`) wired into `phpunit.xml`. So unlike the symlink-vendor worktrees, here it is **safe** to run `php artisan test`, `php artisan migrate`, `php artisan tenants:dump-schema`, and `composer dump-autoload` — they reflect your edits and won't touch the shared `web/vendor`.

- Write **Livewire feature tests**: quick-create modal creates a draft with name+company only (is_active=false, other fields null); inline company create; redirect to edit; completing on `MedicineForm` activates; drafts excluded from API/public list.
- Write a **migration/model test** proving a Medicine row can be inserted with only name+company after the migration.
- Tenant-API feature tests may 404 locally (no tenant context) — test those paths at the service level instead (per repo convention).
- Run `vendor/bin/pint` on changed files. Gate before handing off: `php artisan test` green for the new tests.
- **Never stage `phpunit.xml`, `.env`, or `vendor`.**

## 8. Verification (other agents)
- **browser-preview agent:** run the worktree app (or the deployed tenant post-merge) and confirm: no duplicate tabs, single consistent header, clean margins/separator, single Add button, modal collects name+company, inline company add works, redirect to detail page, draft shows Incomplete badge, completing it works. Screenshot each.
- **mobile-verify agent:** after a medicine is added + completed + activated on the test tenant, confirm it appears in the NCDA Flutter medicines list/detail on the booted emulator.

## 9. Conventions & hygiene
- **Branch-verify every commit in the same bash invocation** (`[ "$(git branch --show-current)" = "feature/medicines-module-ux" ] || abort`) and **stage explicit paths only** — never `git add -A`/`.` (other branches' WIP may be in the tree).
- Conventional commit messages; end with the `Co-Authored-By: Claude Opus 4.8 (1M context)` trailer.
- If you delete/rename an Eloquent relation, grep all consumers first.
- Tenant public URLs (if any) go through `CanonicalHost::hostFor()`, never raw domain.

## 10. Definition of done
- [ ] No duplicate tabs; one consistent header across all tabs; clean separator + margins matching membership-page.
- [ ] Single "Add new medicine" button (opens the modal).
- [ ] Modal: Name + searchable Company + inline add-new-company → creates draft → redirects to detail/edit.
- [ ] Migration makes the four columns nullable; `tenant-schema.sql` regenerated (not hand-edited).
- [ ] Drafts (`is_active=false`/incomplete) excluded from API + public frontend; "Incomplete" badge in admin list.
- [ ] Bilingual lang keys added (en + ne).
- [ ] New Livewire + migration tests green via the worktree's isolated env; pint clean.
- [ ] No `phpunit.xml`/`.env`/`vendor` staged.
