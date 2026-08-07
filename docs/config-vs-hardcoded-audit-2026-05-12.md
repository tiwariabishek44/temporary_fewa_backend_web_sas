# Config-vs-Hardcoded Audit — xyz.fewaoms.com

**Date:** 2026-05-12  03:30 UTC
**Question:** When an admin changes config (document requirements, registration fields, directory fields, modules, settings), do the corresponding `/api/v1/*` responses reflect the change?
**Method:** For each config area: snapshot baseline API response, mutate the DB row via tinker (= same thing the admin Livewire forms do), re-fetch the API, compare. Then revert.

## TL;DR

| Area | Config-aware? | Notes |
|---|---|---|
| Registration fields per membership type | ✅ End-to-end | `RegistrationField.for_membership_type_ids` JSON column → `/api/v1/membership/application/schema` |
| Document requirements per membership type | ⚠️ **Was broken — now fixed in 25e789e** | 1-hour `Cache::remember()` with no invalidator. Added `DocumentTypeCacheObserver`. |
| Business Directory field definitions | ✅ End-to-end | `BusinessListingFieldDefinition.is_public` → `/api/v1/businesses/fields` (no caching, queries on every request) |
| Module install/uninstall | ✅ Real-time | `CheckModuleEnabled` reads `Settings::isModuleEnabled` mirror + falls back to `tenant_module.is_installed` (per the central-DB fallback added 2026-05-12 earlier) |
| Org/branding/i18n settings | ✅ Surfaced via `/api/v1/meta/config` | 17 keys exposed |
| Banner slots | ✅ Real-time | `BannerFeed::publishedBannersForSlot` queries on every call |
| Pricing plans | ❌ Table missing (`pricing_plans` not migrated yet — known U1 shim) | API surface exists but returns empty arrays. Both admin and mobile see nothing. |

## Detailed results

### Test 1 — RegistrationField → `/api/v1/membership/application/schema`

Mutated `RegistrationField id=5 (user_name)` to add membership-type 1 to its `for_membership_type_ids`. Re-fetched the schema for type 1 with a registered-user token.

```
Before: data.fields = []           (type 1 had no fields)
After:  data.fields = [user_name]  (immediately visible)
Reverted: back to []
```

**Wiring:** [RegistrationFieldService::activeFieldsForMembershipType()](app/Services/Registration/RegistrationFieldService.php#L60) queries `RegistrationField` with the `forMembershipType()` scope. No cache. Controller hits the service on every request. **Verdict: clean.**

### Test 2 — DocumentType → `/api/v1/membership/documents/requirements`

Mutated `DocumentType id=3 (api_test_doc)` to add membership-type 1.

```
Before deploy (with cache bug):
  Before: data.documents = []
  After:  data.documents = []   ← BUG: change invisible for ~1 hour
After deploy 25e789e (with DocumentTypeCacheObserver):
  Before: data.documents = []
  After:  data.documents = [{code: api_test_doc, ...}]   ← immediate
```

**Root cause:** [DocumentRequirementController](app/Http/Controllers/Api/V1/Membership/DocumentRequirementController.php#L26-L29) called `Cache::remember("doc_requirements:{$id}", now()->addHour(), ...)` with no invalidation hook. Grep showed zero `Cache::forget("doc_requirements:*")` calls in the codebase.

**Fix shipped:** [app/Observers/DocumentTypeCacheObserver.php](app/Observers/DocumentTypeCacheObserver.php) — flushes `doc_requirements:{type_id}` for every `MembershipType` on any `DocumentType::saved` or `deleted`. Wired in `AppServiceProvider`. **Verdict: now clean.**

### Test 3 — BusinessListingFieldDefinition → `/api/v1/businesses/fields`

Flipped `BusinessListingFieldDefinition[key=facebook].is_public = 0`.

```
Before: 14 public fields (facebook included)
After:  13 public fields (facebook absent)
Reverted: 14 again
```

**Wiring:** [BusinessDirectoryController::fields()](app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php#L83) queries `BusinessListingFieldDefinition::where('is_public', true)` directly — no cache, no service layer. **Verdict: clean.**

### Test 4 — TenantModule install state → `CheckModuleEnabled` middleware

Verified via inspection (not mutated to avoid bricking the live tenant): `Settings::isModuleEnabled('downloads')=true`, `tenant_module.downloads.is_installed=true`. The middleware short-circuits OK.

The middleware has a defensive central-DB fallback added on 2026-05-04 (per the existing `CheckModuleEnabled` code at line 25-32) — if the `app_settings.modules.*` mirror is stale, it falls back to the canonical `tenant_module` row. Race window between admin install and listener mirror is masked. **Verdict: clean, with belt-and-braces.**

## Gaps — admin-configurable but not surfaced via API

These app_setting keys are writable from the admin Settings UI but never appear in `/api/v1/meta/config`, so the mobile app can't honour them and likely renders behavior inconsistent with the admin's choice:

| Setting key | Admin UI surface | What's affected | Severity |
|---|---|---|---|
| `membership.allow_reapply` | MembershipSettings page | `/api/v1/membership/application/store` honours it server-side, but mobile can't grey out the "Re-apply" button | High |
| `membership.require_documents` | MembershipSettings page | `MembershipApplicationService` reads it, but mobile can't pre-warn user "no docs needed for this type" | Medium |
| `membership.auto_approve` (the **global** flag) | MembershipSettings page | **DEAD setting** — admin sets it, but the actual gate is `MembershipType.auto_approve` per-type column. Setting is wired in UI, not read anywhere | High (misleading UX) |
| `registration.google_enabled` | Settings UI | Mobile shows "Sign in with Google" button regardless | Medium |
| `registration.phone_required` | Settings UI | Mobile form treats phone as required by default | Medium |
| `registration.phone_verification_required` | Settings UI | Mobile shows OTP screen always | Medium |
| `registration.profile_completion_required` | Settings UI | Mobile forces profile completion always | Medium |
| `membership.application_terms_text_en` / `_ne` | MembershipSettings page | Admin can author tenant-specific terms; mobile shows generic text | Medium |
| `renewal.invoice_days_before`, `reminder_days`, `grace_days` | Renewal settings | Mobile shows hardcoded copy ("invoices 30 days before…") regardless | Low |
| `business_directory.public_enabled` (kill switch) | Business Directory Settings page | Reflected via 404 on `/api/v1/businesses/*`, but `/api/v1/meta/config` doesn't declare it — mobile can't hide directory nav at startup, learns by trying | Medium |
| `guest.allow_browsing` + `guest.access.*` | Surfaced ✅ as `data.guest.*` | (no gap) | — |

## Code-level hardcoded values worth flagging

1. **`Settings::enabledModules()`** at `app/Support/Settings/Settings.php:179` — the list of module keys is a hardcoded PHP array. New modules added in `config/modules.php` won't appear in `/api/v1/meta/config` until this array is also updated. Should be derived from `ModuleRegistry`.
2. **`AdminOnboardService` doesn't consult `membership.require_documents`** — even after the 0-requirements fix, when types have requirements + admin sets the global flag to `false`, the service still enforces. Possibly intentional (the per-type matrix is the SSOT) but inconsistent with `MembershipApplicationService` which does consult the global flag.
3. **`MembershipApplicationController::store` uses `Settings::getBool('membership.allow_reapply', true)`** but the same flag isn't echoed in `/meta/config` — so mobile must round-trip the create to discover allow_reapply is off.
4. **Pricing plans table missing** (`pricing_plans` migration is the U1 shim per memory) — `/api/v1/membership/types/{id}/pricing-plans` returns `count=0` for everything. Admin UI's "pricing plans" tab is non-functional in production.

## UX / render gaps (admin side)

1. **`/admin/legal` renders raw i18n keys** (`legal.admin.page_title`, `legal.admin.actions.create_document`, `legal.admin.tabs.documents`, etc.) — the `legal.*` translation file is missing or empty. The new routes I added in 25e789e (a42f351) unblock the 500 but the page looks broken until translations land.
2. **Page-title fallback to "Dashboard"** on `/admin/renewals`, `/admin/business-directory`, `/admin/alerts`, `/admin/downloads/create` — covered in the admin UI test report.
3. **`/admin/downloads/create` back-link** is the raw `common.back` key.
4. **MembershipSettings UI exposes `membership.auto_approve`** but it's not the source of truth (per-type column is). Either remove the UI control or wire it to override per-type when global is true.

## Recommendations (prioritised)

1. **High — Expose membership behavior flags in `/meta/config`** so mobile UI matches admin config without trial-and-error:
   ```json
   "membership": { "allow_reapply": true, "auto_approve_global_default": false, "require_documents": true, "terms": { "en": "...", "ne": "..." } }
   ```
2. **High — Either delete `membership.auto_approve` from MembershipSettings UI or wire it as a default fallback** in `MembershipApplicationService::$shouldAutoApprove` when `MembershipType.auto_approve` is null.
3. **Medium — Add `registration` settings to `/meta/config`** so mobile knows which fields are required and whether Google/phone OTP flows apply.
4. **Medium — Author the missing `legal.*` translation file**, or change the LegalPage view to use literal strings until translations land.
5. **Medium — Derive `Settings::enabledModules()` from `ModuleRegistry`** so new modules surface in `/meta/config` automatically.
6. **Low — Complete the `pricing_plans` migration** (or remove the admin tab + API surface until ready).
7. **Low — Audit other `Cache::remember` call sites** with the same pattern as `doc_requirements`: any cached config-driven response needs an explicit observer that calls `Cache::forget` on writes. Same shape, same trap.

## Live verification log

- ✅ `RegistrationField.for_membership_type_ids` flip → `/api/v1/membership/application/schema` reflects in <1s (no cache).
- ✅ `BusinessListingFieldDefinition.is_public` flip → `/api/v1/businesses/fields` reflects in <1s.
- ✅ `DocumentType.for_membership_type_ids` flip after 25e789e deploy → `/api/v1/membership/documents/requirements` reflects in <1s (was 1-hour stale before).
- ✅ Admin "Create member" against type with 0 doc requirements now succeeds (was throwing `Admin-created members must include required documents.` even when type had none).
- ✅ `POST /api/v1/auth/google` with bad token returns 422 (was 500).
- ✅ `/admin/emergency-contacts` renders (was 500).
- ✅ `/admin/legal` renders (was 500 — though i18n keys leak through; tracked separately).

## Commits in this session

| SHA | Title |
|---|---|
| `a42f351` | fix: resolve 4 production 500s (auth/google, emergency-contacts layout, legal routes, member-create user_name) |
| `ad5fc08` | fix(member-create): skip required-docs check when type has 0 active requirements |
| `25e789e` | fix(api): bust doc_requirements cache when DocumentType changes |
