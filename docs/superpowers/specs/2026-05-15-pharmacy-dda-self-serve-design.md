# Pharmacy DDA Info — Member Self-Serve + Admin Management

**Date:** 2026-05-15
**Status:** Approved design, ready for plan
**Branch (web):** `feature/business-directory-admin-create`
**Branch (NCDA mobile):** `feature/business-directory-admin-create` (matching, for coordination)
**Author:** Daisy + Claude

## Problem

The ADR (Adverse Drug Reaction) reporting flow blocks members whose `Member` record has no associated `PharmacyDdaInfo` with a non-empty `dda_license_no`. The current `AdrEligibilityBlockedPage` (NCDA mobile) tells the user to "Contact NCDA admin to add your pharmacy's DDA license number to your profile" — a high-friction dead end. There is no admin UI to manage this data either; admins would have to go through tinker / SQL today.

## Goal

Let members self-serve their DDA license number and pharmacist-in-charge name from the mobile You page (and from the ADR blocker as a deep-link). Give NCDA tenant admins an explicit place to view and edit the same data.

## Non-goals

- DDA license expiry tracking (deferred — `dda_license_expiry` column out of scope).
- License document upload / signed-URL gating (deferred).
- Admin approval / pending-review workflow — design choice is **auto-unlock** on self-save.
- Central superadmin surface — sector_pharma_dda_info is tenant-scoped, managed only in tenant admin.
- Phone number capture in the form — column stays nullable in DB but UI omits it for now.

## Architecture

```
┌──────────────────────────────┐   ┌──────────────────────────────┐   ┌─────────────────────────────┐
│  NCDA mobile (Flutter)       │   │  Laravel web (tenant admin)  │   │  Laravel web (REST API)     │
│                              │   │                              │   │                             │
│  You page                    │   │  Admin → Membership →        │   │  GET  /api/v1/me/pharmacy-  │
│   └─ PharmacyDdaEntryTile ───┼─► │  Members → [Member] →        │   │       dda                   │
│      └─ PharmacyDdaPage      │   │  "Pharmacy DDA" tab          │   │  PUT  /api/v1/me/pharmacy-  │
│                              │   │   └─ form (name, license)    │   │       dda                   │
│  ADR blocker page            │   │                              │   │                             │
│   └─ NO_DDA_LICENSE CTA ─────┘   └──────────┬───────────────────┘   └────────┬────────────────────┘
│      pushes PharmacyDdaPage                  │                                │
└──────────────────────────────────────────────▼────────────────────────────────▼───┐
                                  ┌────────────────────────────────────────────────┐
                                  │  MemberPharmacyDdaService::upsert($member, $d) │
                                  │   - validates member is a pharmacy member      │
                                  │   - PharmacyDdaInfo::updateOrCreate            │
                                  │   - returns fresh model                        │
                                  └────────────────┬───────────────────────────────┘
                                                   ▼
                              sector_pharma_dda_info (tenant DB, Member hasOne)
```

**Single-writer principle:** `MemberPharmacyDdaService` is the only path that writes `PharmacyDdaInfo`. Both the admin Livewire form and the `/api/v1/me/pharmacy-dda` controller call it.

**Eligibility is automatic:** `PharmacyEligibilityService::check()` already keys on `$dda->dda_license_no` non-emptiness (see `app/Services/Adr/PharmacyEligibilityService.php:18-21`). The moment a member saves a non-empty license number, ADR submission unlocks on the next eligibility refresh — no extra wiring needed.

**No schema migration.** The existing table `sector_pharma_dda_info` already has `dda_license_no`, `pharmacist_in_charge_name`, `pharmacist_in_charge_phone` columns (all but member_id nullable). Phone stays nullable and unset by the form.

## Components

### Web (Laravel) — `feature/business-directory-admin-create`

**New service** — `app/Services/Members/MemberPharmacyDdaService.php`

```php
class MemberPharmacyDdaService
{
    public function get(Member $member): ?PharmacyDdaInfo
    {
        return $member->pharmacyDdaInfo()->first();
    }

    /**
     * @param array{dda_license_no: string, pharmacist_in_charge_name: ?string} $data
     */
    public function upsert(Member $member, array $data): PharmacyDdaInfo
    {
        return PharmacyDdaInfo::updateOrCreate(
            ['member_id' => $member->id],
            [
                'dda_license_no' => $data['dda_license_no'],
                'pharmacist_in_charge_name' => $data['pharmacist_in_charge_name'] ?? null,
            ],
        );
    }
}
```

**New API controller** — `app/Http/Controllers/Api/V1/Me/PharmacyDdaController.php`

- `show(Request)` — returns the member's DDA info via `PharmacyDdaResource`, or `null` data on no row.
- `update(UpdatePharmacyDdaRequest)` — calls service `upsert`, returns updated resource.
- Both require `auth:sanctum`. Both load `$request->user()->member` and 404 if not a member.

**New form request** — `app/Http/Requests/Api/V1/Me/UpdatePharmacyDdaRequest.php`

```
dda_license_no              : required|string|max:64
pharmacist_in_charge_name   : nullable|string|max:255
```

**New resource** — `app/Http/Resources/Api/V1/PharmacyDdaResource.php`

```json
{
  "dda_license_no": "DDA-12345",
  "pharmacist_in_charge_name": "Ram Sharma",
  "updated_at": "2026-05-15T10:30:00Z"
}
```

**Route registration** — `routes/api.php`

```php
Route::middleware('auth:sanctum')->prefix('me')->name('api.v1.me.')->group(function () {
    Route::get('pharmacy-dda',  [PharmacyDdaController::class, 'show'])->name('pharmacy-dda.show');
    Route::put('pharmacy-dda',  [PharmacyDdaController::class, 'update'])->name('pharmacy-dda.update');
});
```

**API Tester sync (mandatory)** — append two rows to `database/seeders/ApiEndpointDescriptionsSeeder.php` covering both routes. Per repo rule, in same commit as the route changes.

**Admin Livewire** — `app/Livewire/Admin/Membership/MemberForm.php` + `resources/views/livewire/admin/membership/member-form.blade.php`

- Add `'pharmacy-dda'` to the tab set (existing pattern: `setTab($tab)` updates `$activeTab`).
- New public props: `?string $ddaLicenseNo = null; ?string $pharmacistInChargeName = null;`
- New `mount()` hydration: load from `MemberPharmacyDdaService::get($member)`.
- New `savePharmacyDda()` action: validates + calls `MemberPharmacyDdaService::upsert($member, [...])`, fires success toast.
- Blade partial: `_member-form-pharmacy-dda.blade.php` rendered under the new tab; uses tenant admin design tokens (text-text, border-border, bg-brand-primary — per memory rule on tenant admin design tokens).

**Tests**

- `tests/Unit/Services/Members/MemberPharmacyDdaServiceTest.php` — upsert creates, upsert updates, get returns null when missing.
- `tests/Feature/Api/V1/Me/PharmacyDdaTest.php` — show empty, show populated, update happy path, update validation failures, unauthenticated 401, non-member 404.
- `tests/Feature/Adr/EligibilityClearsAfterDdaUpsertTest.php` — full ADR end-to-end: blocked → upsert DDA → eligibility check returns `eligible: true`.
- Add Livewire test under `tests/Feature/Admin/Membership/MemberFormPharmacyDdaTest.php` — save tab action.

### Mobile (NCDA Flutter) — `feature/business-directory-admin-create`

**New feature module** — `lib/features/pharmacy_dda/`

```
pharmacy_dda/
├── data/
│   ├── models/pharmacy_dda_info.dart      # fromJson / toJson / Equatable
│   └── repositories/pharmacy_dda_repository.dart   # interface + Http impl using existing ApiClient + envelope
├── presentation/
│   ├── bloc/pharmacy_dda_cubit.dart       # states: initial/loading/loaded/saving/error
│   └── pages/pharmacy_dda_page.dart       # form (name + license number), save button, success snackbar
```

**You page tile** — `lib/features/you/widgets/pharmacy_dda_entry_tile.dart`

- Tile inserted in `lib/features/you/view/you_page.dart` between `_BusinessesEntryTile` and `YouSignOutButton`.
- Renders:
  - When license present: `"Pharmacy DDA · {license_no}"` + subtle "Tap to edit" subtext.
  - When license absent: `"Add pharmacy DDA license"` + warning subtext "Required for ADR reporting".
- Tap → `Navigator.push(PharmacyDdaPage.route())`. After page pops with `true`, the YouOverviewCubit refreshes.

**ADR blocker page** — `lib/features/adr/presentation/pages/adr_eligibility_blocked_page.dart`

- `_hintForCode('NO_DDA_LICENSE')` → new copy: `"Add your pharmacy's DDA license number to start filing reports."`
- `_primaryActionForCode('NO_DDA_LICENSE')` → returns `(label: 'Add DDA license', icon: medical_information_rounded, onPressed: push PharmacyDdaPage)`.
- After PharmacyDdaPage save, blocker page is popped and EligibilityBloc is refreshed by caller.

**Tests**

- `test/features/pharmacy_dda/data/models/pharmacy_dda_info_test.dart` — envelope parsing, null vs populated.
- `test/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit_test.dart` — load/save/error states with mocked repo.
- `test/features/pharmacy_dda/presentation/pages/pharmacy_dda_page_test.dart` — golden tests at sm/md/lg; form validation.
- `test/features/adr/presentation/pages/adr_eligibility_blocked_page_test.dart` — assert NO_DDA_LICENSE now shows "Add DDA license" CTA.
- `test/features/you/widgets/pharmacy_dda_entry_tile_test.dart` — empty + populated variants.

## Data flow — happy path (member self-serve)

1. Member taps ADR reporting → eligibility returns `NO_DDA_LICENSE` → `AdrEligibilityBlockedPage` shown.
2. Tap "Add DDA license" CTA → `PharmacyDdaPage` route pushed.
3. Cubit dispatches `load()` → `GET /api/v1/me/pharmacy-dda` → 200 with `data: null` (no row yet).
4. Form renders empty. Member fills license number + (optional) pharmacist name → taps Save.
5. Cubit dispatches `save(...)` → `PUT /api/v1/me/pharmacy-dda` → 200 with new resource.
6. Snackbar "DDA license saved". Page pops with `true`.
7. Caller (`AdrEligibilityBlockedPage`) refreshes EligibilityBloc → `eligible: true` → caller navigates to ADR submit form.
8. You page tile, when next visible, refetches via YouOverviewCubit and renders license-present state.

## Data flow — happy path (admin)

1. Admin opens Member detail in tenant admin panel → "Pharmacy DDA" tab.
2. `MemberForm::mount()` hydrated `$ddaLicenseNo` + `$pharmacistInChargeName` from service.
3. Admin edits → clicks Save → `savePharmacyDda()` validates → calls service → toast "DDA info saved".
4. Eligibility cleared the moment the row exists with non-empty license.

## Error handling

- API: `UpdatePharmacyDdaRequest` validation → 422 with envelope error. Non-pharmacy member → 404 (`error.code: NOT_PHARMACY_MEMBER`). Unauthenticated → 401.
- Mobile: cubit surfaces errors via `error` state; page shows inline field errors (422) or snackbar (5xx/401). Network failures retried automatically once by repository.
- Admin: Livewire validation messages on the tab. Save is idempotent — re-saving same values is safe.

## Security / authorization

- API endpoints are auth-only (`auth:sanctum`).
- Each request scopes to `$request->user()->member` — no `member_id` in body, no IDOR risk.
- Admin form already gated by existing admin guard + permission middleware on the Member detail route. No new permission needed (it's an extension of "edit member").
- No PII added beyond what's already stored.

## Localization

ARB keys (en/ne) added to NCDA mobile:

- `pharmacyDda.tileTitleEmpty` / `pharmacyDda.tileTitleFilled`
- `pharmacyDda.tileSubtitleRequired` / `pharmacyDda.tileSubtitleEdit`
- `pharmacyDda.pageTitle`
- `pharmacyDda.fieldLicense` / `pharmacyDda.fieldPharmacistName`
- `pharmacyDda.saveCta` / `pharmacyDda.savedToast`
- `pharmacyDda.errorLoad` / `pharmacyDda.errorSave`
- `adr.blocker.ddaLicenseCta` (the new CTA on the blocker page)

## Out of scope (deferred)

- License expiry date column + expiry-warning notifications.
- License document upload + private storage flow.
- Admin approval / pending-review state.
- Audit log of DDA edits (Laravel default `updated_at` is enough for now).
- Central superadmin surface.
- Pharmacist phone capture in form.

## Risks

| Risk | Mitigation |
|------|------------|
| Member enters fake license, unlocks ADR | Same risk exists today via "contact admin" — moves the trust point but doesn't change net regulatory posture. Future approval workflow can be layered on. |
| Branch hygiene — DDA work mixed into business-directory branch | User explicitly requested coordination here. PR description should call this out. Spec-doc commit is small, easy to cherry-pick if branches split later. |
| Mobile branch on NCDA repo doesn't match web branch name | Plan creates `feature/business-directory-admin-create` on NCDA too for symmetry. |

## Acceptance criteria

- [ ] Member can add/edit DDA license + pharmacist name from You page without admin intervention.
- [ ] ADR blocker page deep-links to the same edit screen.
- [ ] After save, ADR eligibility returns `eligible: true` on next check.
- [ ] Tenant admin can view + edit the same data from the Member detail page.
- [ ] All writes route through `MemberPharmacyDdaService`.
- [ ] API endpoints registered in `ApiEndpointDescriptionsSeeder`.
- [ ] Unit + feature + Livewire + Flutter widget tests pass.
- [ ] Bilingual (en/ne) localization complete on mobile.
