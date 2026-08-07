# Medicine Catalog v2 — Waves 1 & 2 Design

- **Date:** 2026-07-16
- **Tenant:** NCDA only (module `medicines`, `only_tenants: ['ncda']`)
- **Branch:** `feature/medicines-waves-1-2`
- **Predecessor spec:** `docs/specs/2026-07-14-medicine-catalog-v2-design.md`
- **Status:** approved for implementation

## 1. Why this exists

Wave 1 of Medicine Catalog v2 shipped the entire backend of the Commercial and
Market layers — models, services, events, listeners, policies, migrations,
tests — and then stopped before building anything that consumes it. The claims,
submission and moderation backend is live on NCDA production and **fully
orphaned**: no route, controller, Livewire component or view references it.

Separately, the NCDA Flutter app (`apps/ncda/lib/features/medicine_catalog/`,
~65 Dart files) was built *ahead* of the backend against spec Appendix B. It
declares and calls 16 endpoints; **12 of them do not exist** and return 404.

The full remediation spans several independent subsystems and was decomposed
into five waves (§2). **This spec covers Waves 1 and 2 only.**

## 2. Wave decomposition

| Wave | Scope | Depends on | Covered here |
|---|---|---|---|
| **1 — Admin panel** | Definitions tab first + add/edit/translate form; delete the Import feature | — | ✅ |
| **2 — Settings become real** | Service-layer settings enforcement | — | ✅ |
| 3 — Public catalog | Generic-first flip; suppliers page; the 6 visibility flags; 3 public endpoints + shape fixes; public-vs-auth ruling | 2 | ✗ |
| 4 — Contributor flow | The 9 `me/medicines/*` endpoints + `submissions-queue` + `claims-table` | 2 | ✗ |
| 5 — Mobile | Retire v1 browse, keep the picker, gate leaking entry points, verify v2 | 3, 4 | ✗ |

Waves 1 and 2 are specced together because they touch **disjoint files** (admin
tab IA vs. the service layer) and can therefore be implemented in parallel and
merged as one branch without collision.

### 2.1 Settled decisions from scoping

- **v2 replaces v1 in the mobile app**, but `MedicinePickerSheet` and
  `GET /api/v1/medicines/search` are **preserved** — ADR and Recall both depend
  on them. (Wave 5; recorded here so no wave breaks the picker.)
- **Definitions form = add + edit + translate.** No delete; deactivate instead.
- **Import = delete entirely**, not hide.

## 3. Wave 1A — Definitions tab

### 3.1 Information architecture

Row 1 today is `GENERICS | BRANDS | SETTINGS`. It becomes:

```
DEFINITIONS | GENERICS | BRANDS | SETTINGS
```

`DEFINITIONS` is **first** and is the **default landing tab**. The module is new
enough that no admin muscle memory breaks. It has **no sub-tabs**, matching the
existing `TAB_SETTINGS` shape (`'sub_tabs' => []`).

New entry at the head of `MedicinesPage::TABS`
(`app/Livewire/Admin/Medicines/MedicinesPage.php:50`):

```php
self::TAB_DEFINITIONS => [
    'label' => 'Definitions',
    'permission' => 'medicines.manage',
    'sub_tabs' => [],
],
```

- Component: `admin.medicines.definition-table`
- Permission: `medicines.manage`
- The route host at `routes/tenant-web.php:802-804` already admits any
  `medicines.*` permission and whitelists tab names by regex — **the regex must
  be extended to include `definitions`** or the tab 404s.
- `MedicinesPage::normaliseState()` / `updatedTab()` clamp the public `$tab`
  prop. The new tab must be clamped identically; per the docblock at `:220-234`
  this clamp is load-bearing, not belt-and-braces.
- **The default-tab resolution changes.** `/admin/medicines` with no tab
  currently lands on `generics`; it must land on `definitions`. But the clamp
  falls back to the first tab the admin is *permitted* to see — an admin holding
  only `medicines.settings` must still land on Settings, not be bounced to a
  Definitions tab they cannot view. Default = first **permitted** tab, not
  first tab.
- `LEGACY_TABS` (the pre-v2 alias map at `:156`) is unaffected — `definitions`
  was never a legacy tab name.

### 3.2 The component

`app/Livewire/Admin/Medicines/DefinitionTable.php` — a table of the glossary
(16 DIMS-seeded terms today) with an inline add/edit form.

Per `feedback_never_widen_a_gate_blind` and the defence-in-depth precedent set
by `17a4e7f9`, the component **guards its own permission in `mount()`** with
`abort_unless`. The route middleware is not the only gate.

**Capabilities**

| Action | Allowed | Notes |
|---|---|---|
| Add term | ✅ | Beyond the DIMS-seeded set |
| Edit term + English body | ✅ | |
| Write/edit Nepali translation | ✅ | The primary ask |
| Activate / deactivate | ✅ | Replaces delete |
| Reorder | ✅ | |
| Delete | ❌ | Deactivate instead — a deleted term orphans public `/medicines/definitions` links |

**Fields:** term, group, body (en), body (ne), is_active, order.

### 3.3 The write path — a hard constraint

The form **must** write through
`DefinitionImportService::saveTranslations()`, not through the model directly.

That method is a prepared-but-uncalled write surface: its docblock at `:145-148`
already reasons about *"a Livewire form re-rendering immediately after save"*,
and `refreshTranslatableSuffixes()` exists solely to serve that form. It was
written for this component. The caller was simply never built.

**Blank detection must use `Definition::isBlankTranslation()`
(`app/Models/Definition.php:173`), never `trim()`.**

```php
public static function isBlankTranslation(?string $value): bool
{
    return $value === null
        || preg_replace('/^[\s\x{00A0}\x{200B}\x{3000}]+$/u', '', $value) === '';
}
```

`trim()` strips ASCII whitespace only. A Nepali field containing only a
non-breaking space (U+00A0 — routine from a Word or browser paste), an
ideographic space (U+3000) or a zero-width space (U+200B) would otherwise be
stored as a *real* translation: the public page renders a blank-looking heading
and `Definition::isTranslatedInto('ne')` returns true — the badge lies.

The predicate is deliberately **shared between the write path and the read-side
badge**, so the two cannot drift. The Unicode fix landed ahead of its consumer
in `db52df8d`; this wave supplies the consumer.

### 3.4 Bilingual requirement

Definitions are stored as hybrid-JSON i18n (migration
`2026_07_14_102000_convert_definitions_to_hybrid_json_i18n.php`). Both English
and Nepali are first-class; English is the fallback. Per repo convention all
user-facing strings go through `lang/en/medicines.php` + `lang/ne/medicines.php`.

## 4. Wave 1B — Delete the Import feature

The admin **CSV ImportWizard** is removed entirely. The
`medicines:import-dims` artisan command — which loaded the 1,852 generics and is
a different feature — **stays**.

This surface has history: `feedback_never_widen_a_gate_blind` records that
widening `/admin/medicines` once exposed six unguarded components **including
this bulk CSV importer**. Removal must close the HTTP surface, not merely hide
the tab.

### 4.1 Cut

| Artefact | Path |
|---|---|
| Livewire component | `app/Livewire/Admin/Medicines/ImportWizard.php` |
| Its view | `resources/views/livewire/admin/medicines/import-wizard.blade.php` |
| Service | `app/Services/Medicines/MedicineImportService.php` |
| Controller | `app/Http/Controllers/Admin/Medicines/ImportTemplateController.php` |
| Route | `routes/tenant-web.php:1590` (`admin.medicines.import.template`) |
| Sub-tab (Generics) | `MedicinesPage.php:89-94` |
| Sub-tab (Brands) | `MedicinesPage.php:140-145` |
| Shell route permission | `medicines.import` in the list at `routes/tenant-web.php:803` |
| Permission | `database/seeders/MedicinePermissionsSeeder.php:29` + the docblock at `:13` |
| Test | `tests/Feature/Medicines/CsvImportTest.php` |

There are **two** Import sub-tabs, not one. Both go.

### 4.2 Keep — the line to cut along

`MedicineImportService`'s only consumers are `ImportWizard` and its own test, so
the CSV stack is exclusively the wizard's. But the `Imports/` namespace is
**shared with the DIMS reference importer**:

| Class | Fate | Why |
|---|---|---|
| `Imports/DimsImporter` | **KEEP** | The DIMS command's core |
| `Imports/GenericImporter` | **KEEP** | Shared — reachable from the DIMS path |
| `Imports/DimsImportReport` | **KEEP** | DIMS |
| `DefinitionImportService` | **KEEP** | DIMS + Wave 1A's write path |
| `Console/Commands/ImportDimsCommand` | **KEEP** | Loaded the 1,852 generics |
| `Imports/MedicineImporter` | **ASSESS** | Only reachable from the CSV stack — but prove by grep |
| `Imports/CompanyImporter` | **ASSESS** | Same |

**Do not assume reachability — grep it.** `feedback_relation_delete_grep_consumers`
cost three cascading 500s, and its lesson is to **grep string literals too**:
class names hide in `app()` bindings, `view()` names and container keys, not
only in `use` statements.

### 4.3 Two consequences that will bite

**(a) The negative controls weaken silently.**
`tests/Feature/Admin/Medicines/ComponentPermissionGuardsTest.php:187,190` uses
`medicines.import` as the *wrong permission* that must **not** grant
`CompanyTable` / `IndicationTable` access. Deleting the permission leaves those
rows asserting against a permission that no longer exists — the test still
passes while proving less. **Substitute `medicines.settings`** as the negative
control.

Tests to delete outright (they assert the wizard exists):
`MedicinesPageAccessTest.php:77-82, 169`, `MedicinesPageTest.php:107, 115, 238, 240`,
`ComponentPermissionGuardsTest.php:191`, `MedicineTableStatusTest.php:71`.

**(b) Removing the permission from the seeder does not revoke it.**
`MedicinePermissionsSeeder` uses `updateOrCreate` — idempotent, never deleting.
Tenants that already ran it keep the `medicines.import` row **and its role
grants**. This is `reference_install_only_seeder_trap` in mirror image: the fix
is a **tenant data migration**, not a checklist line.

The migration deletes the `medicines.import` permission row and its
`permission_role` grants, per tenant. It is reversible: restoring Import means
re-running the seeder.

## 5. Wave 2 — Settings become real

Five service-layer changes plus an audit fix. All land in
`MedicineSubmissionService` or the settings service — a deliberately tight blast
radius that cannot collide with Wave 1.

### 5.1 P0 — the moderation split-brain

**Today the admin's "publish instantly" toggle does nothing at all.**

- `SettingsPanel` writes `medicines.moderation.brand_submissions`.
  **No production code reads it.**
- `MedicineSubmissionService:50-55` defines and reads its own key
  `medicines.submissions.auto_approve`. **No code anywhere writes it.**

That orphan key decides `STATUS_PUBLISHED` vs `STATUS_PENDING` at `:75` and
`:139`, so member brand submissions are permanently queued regardless of the
setting.

**Fix:** delete `KEY_AUTO_APPROVE` and `isAutoApprove()`; call
`CapabilityResolver::autoApproves($business, MedicineCapability::SUBMIT_MEDICINES)`
at both sites. Delete the orphan key.

### 5.2 P0 — `SUBMIT_MEDICINES` is never gated

`MedicineSubmissionService` does not inject `CapabilityResolver` at all. A
business in a category whose matrix row says `submit_medicines: false`
(wholesaler-supplier, retailer by default) **can still submit a brand**.

**Fix:** inject `CapabilityResolver`; call
`allows($business, SUBMIT_MEDICINES)` in `submitForOwner()` and
`updateByOwner()` before any write.

Use `CapabilityResolver`, **not** `MedicineCatalogSettings::can()`. The resolver
adds two guards the slug-level API cannot express: the listing must exist and be
**approved** (`:83`), and the category is checked against the business's **own**
directory source via `TradeCategoryService::mayHoldGrants($slug, $source)`
(`:91`). NCDA runs the `ncda_business_listings` fork — source-awareness is not
optional here.

### 5.3 `require_generic_on_submission` is ignored

`MedicineSubmissionService:265` hardcodes `'generic_id' => ['required', ...]`.
Turning the setting off does nothing.

**Fix:** honour `MedicineCatalogSettings::requireGenericOnSubmission()` in
`validateSubmission()`.

### 5.4 `members_may_propose_companies` — CORRECTED: deferred to Wave 4

> **This section was wrong as originally written and is superseded.** It said to
> gate "the company-creation path in `MedicineSubmissionService`". **That path
> does not exist.** Caught by the Wave-2 implementer and verified:
> `validateSubmission():265` hard-requires `company_id => exists:companies,id`,
> and a grep for `Company::|CompanyService|firstOrCreate|company_name` over
> `MedicineSubmissionService.php` returns **no hits**. Every live
> `CompanyService` consumer is admin (`QuickAddMedicine:99`, `CompanyForm:36`,
> `CompanyTable:46`) or `Imports/CompanyImporter:14`, which Wave 1B deletes.
> Gating an *admin's* company creation on a *members* setting would be plainly
> wrong — admin authority is implicit approval, per `BusinessDirectory\Create`.

**The setting is inert in the SAFE direction, so there is no live hole:**

| Direction | Meaning | Today |
|---|---|---|
| OFF | members may not propose companies | **already structurally true** — nothing to enforce |
| ON | members may propose companies | not honoured — but this only **withholds** a permission; it cannot leak one |

This is the distinction that makes it not a P0: §5.1 (orphan key silently queued
everything) and §5.2 (no gate → a retailer submits anyway) are inert **and
leaking**. §5.4 is inert **and safe**. Only the first kind is urgent — "has no
call sites" is not by itself a severity.

**Its real consumer is Wave 4.** The predecessor spec
(`2026-07-14-medicine-catalog-v2-design.md:421`) scopes it to proposing a company
*alongside a brand submission* — the member add-brand form and its API endpoint.
That is the same consumer `defaultPriceTiers()` is already deferred to in §5.7.
Same consumer, same wave.

**Wave 2 instead ships a test pinning the current guarantee:** a member
submission cannot create a company; an unknown `company_id` is refused by
validation. The test's name and docblock must state that it locks a
**deliberate floor until the propose path is designed** — not a permanent
constraint — or Wave 4 will read it as a spec requirement to preserve and build
around it.

**Open contract questions carried to the Wave 4 spec** (do not invent these at
implementation time): does the submission payload accept `company_name`? Does a
proposed company land `is_active=false` or in a pending state? Does it need its
own moderation lane distinct from brand submissions? Does it get its own
`MedicineCatalogAuditLog` row?

### 5.5 Collapse `CommunicationResolver` onto the settings service

`CommunicationResolver:44` hardcodes a duplicate of
`MedicineCatalogSettings::KEY_COMMUNICATION`, and `matrix()` reads the key
**directly** via `Settings::getArray()` instead of delegating — despite its own
MERGE NOTE at `:23-37` saying it should. `CapabilityResolver` was collapsed;
this one was missed.

Consequence: `setMatrix()` (`:179-197`) writes with **no diagonal forcing and no
grantable-slug filter**, unlike `MedicineCatalogSettings::saveCommunication()`.
Both readers force the invariants so nothing fails open, but the two writers
persist different shapes into one row, and a `setMatrix()` write surfaces in
`SettingsPanel::$staleGrants` as a phantom stale grant.

**Fix:** delegate `matrix()` and `setMatrix()` to `MedicineCatalogSettings`.
Delete the duplicate constant. **This is a de-duplication only — no enforcement
is added this wave** (see §5.7).

### 5.6 `updated_by` is always NULL

`SettingsPanel:137-141` calls all five setters without the `$updatedBy`
argument, which every setter accepts. Medicine settings therefore always audit
as NULL.

**Fix:** pass `auth('admin')->id()`.

### 5.7 Deliberately deferred — not forgotten

These settings stay inert this wave **because their consumers do not exist yet**.
Writing enforcement against callers we have not designed is how the split-brain
in §5.1 happened in the first place.

| Setting | Deferred to | Consumer that must exist first |
|---|---|---|
| `isPubliclyVisible()` (6 flags) | Wave 3 | `MedicinesPageController`, `MedicineDefinitionsController` |
| `supplierPhoneRequiresLogin()` | Wave 3 | The supplier rail on the brand page |
| `defaultPriceTiers()` | Wave 3 (meta) + 4 (member form) | `MedicineMetaController`; the add-brand form |
| `CommunicationResolver::canMessage()` | Wave 3 | The "Contact supplier" CTA |
| `membersMayProposeCompanies()` | Wave 4 | The member add-brand form's propose path — see the §5.4 correction |

**Wave 2's boundary is "settings that gate writes."** Wave 3's is "settings that
gate public reads." That boundary follows the dependency graph, which is what
lets the two waves ship independently.

## 6. Testing

### 6.1 Wave 1A

- **Unicode blank (the critical one):** a Nepali body of only `"\u{00A0}"` →
  stored blank, `isTranslatedInto('ne')` false, badge says untranslated. Repeat
  for U+200B and U+3000.
- A real Nepali translation round-trips and the badge flips.
- Tab order: `definitions` is index 0; it is the default landing tab.
- The route host serves `/admin/medicines/definitions` (regex extended).
- `abort_unless` in `mount()` — an admin without `medicines.manage` is denied.
- Add a term; edit a term; deactivate a term; **no delete affordance exists**.
- English-fallback rendering when Nepali is absent.

### 6.2 Wave 1B

- `GET /admin/medicines/import/template/companies` → 404 (route gone).
- Neither Import sub-tab renders for any permission set.
- `medicines.import` is absent from the seeder; the tenant migration clears
  existing rows + grants; the migration is reversible.
- Substituted negative controls still fail closed.
- **`medicines:import-dims` still runs.** This is the regression that matters —
  prove the DIMS path survives the cut.

### 6.3 Wave 2

- "Publish instantly" ON → a submitted brand is `STATUS_PUBLISHED` and
  `MedicineApproved` fires. OFF → `STATUS_PENDING` + `MedicineSubmitted`.
  **This test fails on `main` today** — it is the P0's regression test.
- A retailer (`submit_medicines: false`) is refused by `submitForOwner()` **and**
  `updateByOwner()`.
- An unapproved listing is refused even in a permitted category.
- Source-awareness: an `ncda_business_listings` business is resolved against the
  fork, not `business_listings`.
- `require_generic_on_submission` OFF → a brand submits without `generic_id`.
- `members_may_propose_companies` OFF → inline company creation is refused.
- `CommunicationResolver::setMatrix()` and
  `MedicineCatalogSettings::saveCommunication()` persist an **identical** shape;
  the diagonal is forced off through both.
- A settings save records `updated_by`.

### 6.4 Gates

- **`BladeViewsCompileTest` is mandatory** before any deploy touching medicines
  views. Not running it is exactly what 500'd every generic and brand page
  during the Wave 1 deploy (`reference_blade_inline_php_mispair`). Use the block
  form `@php ... @endphp`, never inline `@php(...)`, in catalog views.
- Tests run against a **per-agent throwaway MySQL 8 container**, never the
  shared `:3306`. Prove the run hit the container.
- Worktree tests can silently execute `main`'s code via the shared `vendor` —
  hardlink a private vendor and verify with a negative control
  (`reference_worktree_tests_run_against_main`).
- An adversarial **review agent** must pass on the diff before the merge gate.
  Green tests alone are not sufficient.

## 7. Execution

- **Worktree:** `.worktrees/w-medicines-w12`; **branch:** `feature/medicines-waves-1-2`.
- Three parallel subagents on disjoint files: **1A** (tab IA + component + views),
  **1B** (deletion + migration + test surgery), **2** (service layer).
  `MedicinesPage.php` is touched by 1A and 1B — **sequence those two edits or
  assign both to one agent** to avoid an edit war
  (`feedback_one_writer_per_worktree`).
- Commit after every agent; verify the branch in the same bash invocation; stage
  explicit paths only, never `git add -A`.
- No `/api/v1/*` routes change in these waves, so no
  `ApiEndpointDescriptionsSeeder` sync is required. Wave 3 and 4 will need it.
- **Merge/deploy is a gate** — confirm with the user; it reaches production.

## 8. Out of scope

The 12 missing API endpoints; the public generic-first flip; the suppliers page;
the moderation queues; all mobile work. Waves 3–5, each with its own spec.

## 8.1 MUST-DO carry-forwards for Wave 4 (found during Wave 2)

Not open questions — known defects Wave 4 **must** close. Recorded here because
each needs a caller only Wave 4 builds.

### `MedicineClaimPolicy` has ZERO invocations

`app/Policies/MedicineClaimPolicy.php` gates `update()`, `delete()` and `view()`
on `ownsClaimingBusiness()` — which implements the **exact** `(id, source)` pair
check, and whose docblock independently reasons that `user_id` must not be the
key because listings change hands. The check is **correct**.

**Nothing calls it.** Verified: `grep -rnE "authorize\(.*[Cc]laim|can\(.*[Cc]laim|Gate::.*[Cc]laim"`
over `app/` and `routes/` returns **zero hits** outside `Policies/` itself.
`authorize('update', ...)` exists for `BusinessListing`, `NcdaBusinessListing`
and `ProductListing` — never for a medicine claim.

So `MedicineClaimService::updateByOwner(MedicineClaim, array)` taking no
`$userId` is a **deliberate separation** (ownership is the policy's job), not an
oversight — but the policy it delegates to is never reached. **A correct-looking
gate that nothing invokes is the §5.1 orphan-key pattern one layer up**, and by
the §5.4 severity rule it is inert-and-**leaking**: unwired ⇒ permission granted
⇒ P0 the moment Wave 4 adds a caller.

**Wave 4 must wire `$this->authorize('update', $claim)`** (and `delete`/`view`)
in the `me/medicines/claims/*` controllers. Deliberately not changed in Wave 2:
the fix needs a caller that does not exist yet, and forcing one now would decide
Wave 4's endpoint shape from the wrong end.

> **Contrast with the brand path**, which WAS fixed in Wave 2 (`1a2a3c28`):
> `Medicine` has **no policy at all** *and* `MedicineSubmissionService` ignored
> the `$userId` it was already handed — two missing layers, and a live signature
> to fix. The claim path has one correct layer that is merely unreached.
> Different defects, different waves.

### Refusals split across two exception types — an oracle risk

`MedicineSubmissionService` now refuses via **two** types:
`MedicineSubmissionException` (no listing on the brand's source) and
`CapabilityDeniedException` (not the owner / role lacks the capability).

Wave 2 deliberately made "not mine" / "role may not" / "no such brand"
indistinguishable **within** `CapabilityDeniedException` — only the log message
differs — so the API cannot be used as an existence oracle. **If Wave 4 maps the
two exception types to different HTTP statuses, it reintroduces that oracle at
the transport layer.** Map **both to a uniform 403**.

## 9. Open questions carried forward

- **Public vs. auth.** Spec §10 heads nine endpoints "Public (no auth)"; all
  nine shipped behind `auth:sanctum`. Wave 3 must rule on this explicitly rather
  than discover it. The mobile transport already omits the header when no token
  exists, so the blocker is UI gating, not transport — and `GuestAccessFlags`
  has no `medicines` key yet.
- **Slug vs. int filters.** Appendix B ruled `?generic_id=` int canonical; the
  code ships slugs canonical with ids as deprecated aliases. Both work; the
  frozen contract and the code disagree about which is canonical. Wave 3.
- **The stray `test` generic (id=1)** in NCDA production predates the import.
  Harmless; flagged for the user before removal.
