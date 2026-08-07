# Pharmacy DDA — capture *next renewal date* (mobile) + sector-gate the admin tab

**Date:** 2026-06-13
**Repos:** `fewaoms-saas/web` (Laravel backend + admin) and `fewaoms_clients_apps/ncda` (NCDA Flutter app)
**Branches:** web `feature/pharmacy-dda-renewal-sector-gate`, mobile `feature/pharmacy-dda-renewal`

## Problem

1. The NCDA mobile Home page shows a **DDA renewal countdown that is 100% fake** —
   `home_dda_renewal_card.dart` hardcodes `_daysRemaining = 92` and a green "ACTIVE"
   status, with a code comment to "wire it to the real DDA term once the endpoint is
   available." There is no `next_renewal_date` anywhere — backend column, API field, or
   mobile model.

2. The web admin **member-details "Pharmacy DDA" tab is shown for every tenant**,
   including generic / non-pharmacy ones. It should only appear for pharmacy/medical
   tenants.

## Goals

- **G1 (mobile + backend):** Stop showing a fake countdown. Collect an **optional next
  renewal date** in the existing pharmacy-DDA form, persist it to the backend, and render
  a **real** countdown on Home. When no date is set, Home shows a **prompt-to-add** card.
- **G2 (web admin):** Show the member-details **"Pharmacy DDA" tab only for
  pharmaceutical tenants** — gated on the tenant having the ADR module enabled.

## Locked decisions (from product owner, 2026-06-13)

| Decision | Choice |
| --- | --- |
| Gate mechanism | **Module enabled** — `Settings::isModuleEnabled('adr_reporting')`. *(Revised from "tenant sector" after review: NCDA currently sits on the `generic` sector and moving it to a new empty `pharmacy` sector would shrink its superadmin App Store. The DDA license is the ADR precursor, so gating on the ADR module is both safer — zero prod sector change — and semantically correct.)* |
| Gate scope | **Web admin tab only.** Mobile You-page tile + Home card stay visible for all authenticated members on the NCDA build (it is inherently pharmacy) and self-hide on `NOT_PHARMACY_MEMBER` / fetch error. |
| Next renewal date | **Optional** (`nullable|date`) |
| Home empty state | **Prompt to add** (taps through to the pharmacy-DDA form) |
| Admin form field | Add `next_renewal_date` to the admin Pharmacy-DDA tab too, for parity with the record the mobile writes (only *tab visibility* is module-gated, not the field). |

## Current state (verified)

**Backend (`fewaoms-saas/web`):**
- Table `sector_pharma_dda_info`: `id`, `member_id` (unique FK), `dda_license_no` (varchar 64, nullable, indexed), `pharmacist_in_charge_name` (nullable), `pharmacist_in_charge_phone` (nullable), timestamps. **No renewal date.**
- Model `app/Models/PharmacyDdaInfo.php` — `$table = 'sector_pharma_dda_info'`, fillable `member_id, dda_license_no, pharmacist_in_charge_name`.
- API `routes/tenant-api.php:392-395`: `GET|PATCH /api/v1/me/pharmacy-dda`.
  - Controller `app/Http/Controllers/Api/V1/Me/PharmacyDdaController.php` → `MemberPharmacyDdaService`.
  - **`MemberPharmacyDdaService::upsert()` explicitly whitelists** keys (`dda_license_no`, `pharmacist_in_charge_name`) — unknown keys are dropped, so the new field must be added here.
  - Request `app/Http/Requests/Api/V1/Me/UpdatePharmacyDdaRequest.php`: `dda_license_no` required, `pharmacist_in_charge_name` nullable.
  - Resource `app/Http/Resources/Api/V1/PharmacyDdaResource.php`: returns `dda_license_no, pharmacist_in_charge_name, updated_at`.
- Admin Livewire `app/Livewire/Admin/Membership/MemberForm.php` (props `ddaLicenseNo`, `pharmacistInChargeName`; `savePharmacyDda()`), partial `resources/views/livewire/admin/membership/partials/_member-form-pharmacy-dda.blade.php`, tabs array `resources/views/livewire/admin/membership/member-form.blade.php:99-110` (`'pharmacy-dda'` entry at line 108) — **shown unconditionally**.
- Sectors: `app/Models/Sector.php` (central), `tenants.sector_id` → `Tenant::sector()`. `SectorSeeder` seeds **only** `generic, cooperative, ngo, tourism, trade`. **`pharmacy` and `medical` keys are referenced in `config/modules.php` (`default_sectors` of the medicines module) but never seeded.** Module installs are canonical in `tenant_module`; `CheckModuleEnabled` ignores sector — so reassigning a tenant's `sector_id` does NOT change its enabled modules.
- Reading current sector in admin uses the `tenant()` helper, e.g. `app/Livewire/Admin/AppStorePage.php:34` → `$tenant?->sector?->key ?? 'generic'`.
- API tester sync seeder: `database/seeders/ApiEndpointDescriptionsSeeder.php` (pharmacy-dda entries ~lines 751-754) — **must** be updated on any `/api/v1/*` change.

**Mobile (`fewaoms_clients_apps/ncda`):**
- Feature folder `lib/features/pharmacy_dda/`: model `data/models/pharmacy_dda_info.dart` (`ddaLicenseNo`, `pharmacistInChargeName`, `updatedAt`; JSON keys `dda_license_no`, `pharmacist_in_charge_name`, `updated_at`), repository `data/repositories/pharmacy_dda_repository.dart` (`fetch()` GET, `upsert()` PATCH; `PharmacyDdaValidationException` for 422), cubit `presentation/bloc/pharmacy_dda_cubit.dart`, form page `presentation/pages/pharmacy_dda_page.dart`.
- Home: `lib/features/home/widgets/home_dda_renewal_card.dart` (dummy, hardcoded 92 days), wired in `lib/features/home/view/home_page.dart` under the membership overview, guarded to authenticated members only.
- You page tile: `lib/features/you/widgets/pharmacy_dda_entry_tile.dart`, hosted in `lib/features/you/view/you_page.dart` (~965-1017).
- L10n: `lib/l10n/arb/app_en.arb` (+ `app_ne.arb`) carry `pharmacyDda*` keys.
- The app has **no sector awareness today**; meta-config `GET /api/v1/meta/config` already ships `modules`. (Not needed for this work since mobile gating is out of scope.)

---

## Design

### Part A — Backend (`fewaoms-saas/web`)

**A1. Schema**
- New **tenant** migration `add_next_renewal_date_to_sector_pharma_dda_info`: add `next_renewal_date DATE NULL` (after `pharmacist_in_charge_phone`). Reversible `down()` drops the column.
- `PharmacyDdaInfo` model: add `next_renewal_date` to `$fillable`; add cast `'next_renewal_date' => 'date'`.
- Regenerate `database/schema/tenant-schema.sql` via `php artisan tenants:dump-schema` (never hand-edit — project rule).

**A2. API** (`/api/v1/me/pharmacy-dda`)
- `UpdatePharmacyDdaRequest::rules()`: add `'next_renewal_date' => ['nullable', 'date']`.
- `MemberPharmacyDdaService::upsert()`: extend whitelist — if `array_key_exists('next_renewal_date', $data)` set it on `$attributes` (allowing explicit null to clear).
- `PharmacyDdaResource::toArray()`: add `'next_renewal_date' => optional($this->resource->next_renewal_date)->toDateString()` (`YYYY-MM-DD`, null when unset).
- Update **both** `ApiEndpointDescriptionsSeeder` entries (GET response + PATCH body) to document `next_renewal_date` (nullable date). Keep the `<!-- auto-seeded -->` marker rules.

**A3. Admin form parity** (same record the mobile writes; field shown whenever the tab is shown)
- `MemberForm.php`: add `public ?string $nextRenewalDate = null;`; hydrate from `pharmacyDdaInfo` in `hydrateFromMember()`; add validation `'nextRenewalDate' => ['nullable', 'date']`; pass `next_renewal_date` into the `savePharmacyDda()` upsert payload.
- `_member-form-pharmacy-dda.blade.php`: add a `type="date"` input bound to `nextRenewalDate`, labelled "Next renewal date" (optional).

**A4. Admin-tab gate (module-based)** — *revised from sector-based; see Locked decisions*
- No sector, seeder, or tenant-data changes. Gate purely on the tenant having the ADR module enabled: `\App\Support\Settings\Settings::isModuleEnabled('adr_reporting')` (tenant-context; the DDA license is the ADR precursor). Mirrors the existing admin Blade idiom (`settings-page.blade.php`).
- Gate the admin tab in `member-form.blade.php`: build the tabs array so the `'pharmacy-dda'` entry is included only when `Settings::isModuleEnabled('adr_reporting')`.
- Server-side guard in `MemberForm.php`: `setTab('pharmacy-dda')` and `savePharmacyDda()` `abort(403)` when the module is disabled, so a non-pharma tenant cannot reach the panel even by crafted requests.
- **Fail-safe:** module disabled → tab hidden + actions blocked. Generic tenants don't have `adr_reporting` installed → tab hidden, exactly the intended outcome.

**A5. Tests (backend)**
- `Feature/Api/V1/Me/PharmacyDda*`: PATCH accepts and persists `next_renewal_date`; GET returns it as ISO date; null allowed; invalid date → 422.
- `Feature/Admin/Membership/MemberFormPharmacyDdaTabTest`: pharmacy-dda tab present when `adr_reporting` enabled, absent when disabled; `setTab`/`savePharmacyDda` 403 when disabled; `nextRenewalDate` round-trips through the admin form when enabled. (Module toggled in tests via `AppSetting` `modules.adr_reporting` + `Settings::flushCache()`.)

### Part B — Mobile (`fewaoms_clients_apps/ncda`)

**B1. Data layer**
- `PharmacyDdaInfo`: add `final DateTime? nextRenewalDate;`. In `fromJson`, parse `json['next_renewal_date']` (date-only string, null-safe via `DateTime.tryParse`). In `toUpdateBody()`, include `'next_renewal_date'`: format as `YYYY-MM-DD` when set, `null` when cleared.
- `pharmacy_dda_repository.dart`: `upsert(...)` gains a `DateTime? nextRenewalDate` parameter and serializes it; preserve `PharmacyDdaValidationException` mapping (422 → field errors keyed `next_renewal_date`).
- `pharmacy_dda_cubit.dart`: thread `nextRenewalDate` through `save(...)`; surface its field error.

**B2. Form** (`pharmacy_dda_page.dart`)
- Add a clearable **"Next renewal date (optional)"** date-picker field below pharmacist name. Pre-fill from the loaded `info.nextRenewalDate`. Allow clearing back to null. Submit the chosen date through the cubit.
- Date handling: send AD (Gregorian) `YYYY-MM-DD`. Display the picked date using the app's existing member/term date convention; if a Nepali (BS) display helper already exists in the app, show BS alongside AD. **No BS-date entry** in this scope.
- L10n: add `pharmacyDdaFieldNextRenewal` (label) + hint/validation keys to `app_en.arb` and `app_ne.arb`; run codegen.

**B3. Home card** — replace dummy with real, stateful card
- `home_dda_renewal_card.dart` becomes data-driven via a small cubit that calls `PharmacyDdaRepository.fetch()` (mirror the You-page host pattern):
  - **loading** → lightweight placeholder/skeleton.
  - **has `nextRenewalDate`** → countdown card: days remaining + status colour (green `> 30d`, amber `<= 30d`, red overdue/past) + the formatted date. Replaces the hardcoded values.
  - **no date** (record exists or null) → **prompt-to-add** card ("Set your DDA renewal date") that taps through to `pharmacy_dda_page.dart`.
  - **fetch error / NOT_PHARMACY_MEMBER / not a member** → hidden (`SizedBox.shrink()`).
- Keep placement (below membership overview) and the existing authenticated-member guard.
- L10n for the new card strings (countdown label, "days remaining", overdue, prompt CTA).

**B4. Tests (mobile)**
- Model: `fromJson`/`toUpdateBody` round-trip with `next_renewal_date` set and null.
- Repository: `upsert` serializes the field; 422 maps to `next_renewal_date` field error.
- Home card widget: prompt-to-add when null; countdown + correct status colour when set (boundary cases >30 / ≤30 / overdue); hidden on error.
- Form: picker pre-fills, clears, and submits the value.

---

## Out of scope
- Mobile module/sector-gating (per the "web admin only" choice). The NCDA You-page tile + Home card remain visible for all authenticated members on the NCDA build and self-hide on `NOT_PHARMACY_MEMBER` / fetch error.
- BS-date *entry* (store AD; display may render BS).
- Notifications/reminders based on the renewal date (could be a future follow-up).

## Risks & mitigations
- **Gate correctness.** Tab shows iff the tenant has `adr_reporting` enabled (`tenant_module` mirror via `Settings::isModuleEnabled`). NCDA has ADR installed → tab shows; generic tenants don't → tab hidden. No prod tenant-data change, fully reversible (the gate is pure code).
- **API-tester sync** is non-negotiable; the `ApiEndpointDescriptionsSeeder` edit ships in the same backend PR.
- **tenant-schema.sql** was regenerated via `tenants:dump-schema` (never hand-edited) and verified to contain only the new column.

## Delivery
- Two PRs: **backend first** (mobile depends on the new field/contract), then mobile. Each adversarially reviewed before merge.
- Backend deploy must run: central + tenant migrations + `apis:sync` + `ApiEndpointDescriptionsSeeder` (no sector seeders — gate is code-only).
- Web merge auto-deploys to production via the self-hosted runner → confirm at the merge/deploy gate. Mobile merge to `main` does not auto-deploy (APK build is a separate, deferred step).
