# Medicine Catalog v2 — DIMS Reference, Contributed Brands, Supplier Market

**Date:** 2026-07-14
**Tenant:** NCDA only (module `medicines`, `only_tenants: ['ncda']`)
**Supersedes/extends:** `docs/specs/2026-05-15-medicines-module-design.md` (which deferred "Member contributions / moderation queue" to a later version — this is that version)
**Locale:** English only. No `_en`/`_ne` hybrid-JSON migration in this scope.

---

## 1. Why

The `medicines` module shipped in May 2026 with the right shape but no content and no contributors. It is an island: admin-only CRUD, an empty catalog, and no link to the pharmacy operations around it.

Meanwhile a DIMS Nepal dataset (`dims-data/`, extracted from the DIMS Nepal Android app) sits unimported at the repo root. It contains a complete clinical drug reference — 1,853 generics with dosing, contraindications, interactions and pregnancy risk, classified under a 19-root therapeutic tree — plus a plain-English glossary of the terminology.

This spec does three things:

1. **Reference layer** — import DIMS up to (and including) the generic. Explicitly NOT brands and NOT companies from DIMS.
2. **Commercial layer** — let manufacturers and importers contribute their own brands under those generics, with units and tier pricing.
3. **Market layer** — let wholesalers and suppliers declare what they sell, and let retailers find and contact them.

Each layer is independently useful. Layer 1 alone gives NCDA a public drug reference no one else in Nepal publishes.

---

## 2. Non-goals

- Importing DIMS `brands.json` (9,471 rows) or `companies.json` as *brand* data. Companies are seeded as catalog records; brands come from members.
- Bilingual (Nepali) catalog content. English only for now.
- Wiring Price List (`price_items`) or Availability Networks to the catalog. **Availability integration is a separate, later effort** — see §12.
- ATC codes, schedule/Rx-vs-OTC status, decomposed strength (value+unit). Not asked for; not added.
- A medicine-category taxonomy. Therapeutic class already serves this purpose (decided 2026-07-14).

---

## 3. Vocabulary

The DIMS ladder, top to bottom. This is the spine of the whole design and the terms below are used with exactly these meanings throughout:

| Level | Term | Meaning | Owner |
|---|---|---|---|
| 1 | **System** | Widest grouping — the body system or problem class a drug acts on. | Admin (DIMS) |
| 2 | **Subsystem** | Narrower grouping inside a system. Recursive, up to 3 levels deep. | Admin (DIMS) |
| 3 | **Therapeutic class** | The functional drug class. | Admin (DIMS) |
| 4 | **Generic** | The molecule. Carries all clinical knowledge. **1,853 of these.** | Admin (DIMS) |
| 5 | **Brand** | A finished, marketed product: name + strength + unit + price + one company. | **Members** (moderated) |
| — | **Company** | The maker of a brand. A catalog record. **May exist with no real business behind it.** | Admin (seeded) + members (proposed) |
| — | **Indication** | A condition a generic treats (or must not treat → contra-indication). | Admin (DIMS) |
| — | **Pregnancy category** | FDA-style risk grade A/B/C/D/X. | Admin (DIMS) |

In the schema, the existing `medicines` table **is** the Brand table (it requires `company_id`, carries strength/form/pack). Wherever this spec says "brand", the table is `medicines`.

---

## 4. Layer 1 — Reference (DIMS import)

### 4.1 Source data

`dims-data/` at the repo root, exported from `dims.db`. Ships into the repo at `database/seeders/data/dims/` so the import can run on production.

| File | Source rows | Rows imported | → table |
|---|---|---|---|
| `systems.json` | 19 roots, nested to 3 levels | **128** nodes | `systemics` |
| `therapeutic.json` | 400 | 400 | `therapeutics` |
| `generics.json` | 1,853 | **1,852** | `generics` |
| `indications.json` | 1,654 | 1,654 | `indications` |
| `pregnancy.json` | **21** | 21 | `pregnancy_categories` (new) |
| `terminology.json` | 16 terms | 16 | `definitions` (new) |
| `companies.json` | 258 | 258 | `companies` — catalog records only, **no brands** |
| `brands.json` | 9,471 | — | ❌ **not imported. Not shipped in the repo.** Brands come from members. |
| `hierarchy.json` | — | — | reference only (same tree as `systems.json` + classes) |

Derived: **2,073** `generic_therapeutic` rows, **9,089** `generic_indication` rows. Full import ≈ 8s.

#### 4.1.1 What the data actually does (verified against the files, not assumed)

These bit the importer. They are recorded because the next person to touch this will assume otherwise.

- **`pregnancy_id: "0"` is a REAL grade** — "Not Classified", carried by **569 generics**. It is *not* an absence. Treating it as null mislabels 569 drugs as having no pregnancy data at all.
- **2 generics reference `pregnancy_id: "24"`, which does not exist** in `pregnancy.json`. Imported as NULL, with a warning.
- **1,853 generics yield 1,852 rows** — "Pyritinol" appears twice (ids 3187/3355) and `generics.name` is unique. Merged, last-non-empty-wins.
- **Therapeutic names are NOT unique.** DIMS reuses 17 of them across systems ("Antacids" ×4), producing 18 slug collisions. The natural key must be **`(name, systemic_id)`**, never `name` alone.
- **Indications differ only by case** — `Rickets`/`rickets`, `Skin Grafting`/`Skin grafting`. A case-folded natural key collapses them on re-import and silently re-points `generic_indication` links to the wrong indication. **Natural keys must be exact.** This is idempotent in row *count* but not row *identity* — the worst failure mode, because nothing looks wrong.
- **212 generics have ZERO therapeutic classes; 291 have two to five.** A scalar `therapeutic_id` can represent neither. This is why §4.2's pivot is mandatory, not a nicety.
- **DIMS ships no contra-indication ID list — only prose.** Every `generic_indication` row the importer creates is therefore `type = indication`; contra-indications live solely in `contra_indication_text`. **The typed pivot is real but only half-fillable from DIMS.** The `contra_indication` half is there for admin curation later.

#### 4.1.2 Import invariants

- **Additive, never pruning.** A re-import must not delete admin-curated pivot rows.
- **`is_primary` is claimed from DIMS only when no primary already exists.** So re-running the importer on production cannot destroy curation. An importer you are afraid to re-run is not idempotent in any useful sense.
- **Filters match ANY of a generic's classes, not just the primary** — otherwise a drug whose second class is "Antacids" vanishes from the Antacids filter.

### 4.2 Schema changes

**`generics`** — add, all nullable:

| Column | Type | DIMS source |
|---|---|---|
| `general_dose` | text | `clinical.dose.general` |
| `interactions` | text | `clinical.interaction` |
| `indication_text` | text | `clinical.indication` (prose) |
| `contra_indication_text` | text | `clinical.contra_indication` (prose) |
| `pregnancy_category_id` | FK → `pregnancy_categories`, nullOnDelete | `pregnancy_id` |

Existing columns already cover `adult_dose`, `child_dose`, `renal_dose`, `side_effects`, `precautions`, `administration`, `mode_of_action`.

> **Why both `indication_text` and the `generic_indication` pivot?** The prose is what a pharmacist reads; the pivot is what the search filter queries. DIMS ships both because they serve different consumers. Do not collapse them.

**`pregnancy_categories`** — NEW.

```
id          bigint pk
code        varchar(32)     -- "A", "B", "A+B", "Not Classified"
note        text            -- full explanatory text
sort_order  int
is_active   bool default 1
timestamps
```

**`generic_therapeutic`** — NEW pivot, replaces the scalar `generics.therapeutic_id`.

```
generic_id      FK → generics, cascadeOnDelete
therapeutic_id  FK → therapeutics, cascadeOnDelete
is_primary      bool default 0
unique (generic_id, therapeutic_id)
```

DIMS gives each generic a `therapeutic_ids[]` **array**; the current single FK cannot hold it. Migration must:
1. Create the pivot.
2. Backfill one row per existing `generics.therapeutic_id`, `is_primary = true`.
3. Drop `generics.therapeutic_id`.
4. Update all consumers (`GenericTable` filter, `GenericForm`, public generic page, `/api/v1/medicines/generics`).

**`definitions`** — NEW. Seeded from `terminology.json`.

```
id                bigint pk
group             enum('ladder','other_words','medical_details')
level             tinyint NULL     -- 1..5, ladder only
name              varchar(160)     -- NOT unique: "Indication" appears twice, by design
explanation       text
example           text NULL
example_explained text NULL
sort_order        int
timestamps
```

> **No unique index on `name`.** `terminology.json` defines "Indication" twice — once as the hierarchy concept (what a generic treats), once as the medicine's own summary line. A unique constraint would silently eat one.

### 4.3 Importer

Artisan command `medicines:import-dims`, idempotent, re-runnable, safe on production.

- Upserts by natural key (name/slug), never duplicates on re-run.
- Order: pregnancy → systems (recursive) → therapeutics → indications → generics → generic pivots → companies → definitions.
- `--fresh` flag truncates catalog reference tables first (guarded: refuses if any member-contributed brand exists).
- Reports counts per table; dry-run mode.
- Wired into the admin **Generics → Import** sub-tab as well as CLI.

---

## 5. Layer 2 — Commercial (brands, units, tiers)

### 5.1 Units

**`units`** — NEW. Replaces `medicine_forms` AND `pack_sizes` (both retire).

```
id          bigint pk
name        varchar(100)
slug        varchar(100) unique
sort_order  int
is_active   bool default 1
timestamps + softDeletes
```

Seeded: Tablet, Capsule, Strip, Box, Carton, Bottle, Vial, Ampoule, Sachet, Tube, ml, gm, Drop. Admin can add more from the **Brands → Units & Tiers** sub-tab.

> `medicine_forms` (tablet/syrup/injection) *were already units* — they are dispensing units. `pack_sizes` ("5ml", "1") was a worse encoding of unit + quantity. Collapsing both into `units` is a **dedup**, not an addition. Migration maps `medicine_forms` rows into `units` and rewrites `medicines.form_id` → `medicines.*` price rows (see 5.3); `pack_sizes` data is preserved in the price rows' `qty`.

### 5.2 Price tiers

**`price_tiers`** — NEW, FIXED list. Seeded and undeletable (model guard).

```
id     bigint pk
key    enum('stockist','distributor','wholesale','retail','mrp') unique
label  varchar(60)
sort_order int
```

Deliberately the same five names as the existing `price_item_tiers` enum, so the vocabulary is consistent across the codebase.

### 5.3 Per-brand pricing

**`medicine_prices`** — NEW. The unit↔tier linkage is made **per medicine, at medicine-add time**, by whoever adds it (admin or an authorised business).

```
id           bigint pk
medicine_id  FK → medicines, cascadeOnDelete
tier_id      FK → price_tiers, restrictOnDelete
unit_id      FK → units, restrictOnDelete
qty          int NULL        -- how many base units in this tier's pack (pack→tab = 10)
price_npr    decimal(12,2)
unique (medicine_id, tier_id)
timestamps
```

Example — brand *Lukast 4mg*:

| tier | unit | qty | price |
|---|---|---|---|
| MRP | Tablet | 1 | 7.00 |
| Retail | Strip | 10 | 70.00 |
| Wholesale | Box | 100 | 650.00 |
| Stockist | Box | 100 | 590.00 |

All rows optional **except MRP, which is compulsory** on brand submission.

`qty` is the "pack-to-tab" number — it is what makes prices across tiers comparable, and what lets the UI show "Rs 6.50/tablet" for a box.

### 5.4 Brands (`medicines`)

Add:

| Column | Type | Notes |
|---|---|---|
| `status` | enum(`draft`,`pending`,`published`,`rejected`) default `draft` | moderation state |
| `source` | enum(`seed`,`admin`,`member`) default `admin` | provenance |
| `created_by_business_id` | unsignedBigInteger NULL, **no FK constraint** | the contributing business listing |
| `created_by_business_source` | varchar(64) NULL | `ncda_business_listings` \| `business_listings` |
| `submitted_at`, `approved_at`, `approved_by`, `rejected_at`, `rejected_by`, `reject_reason` | | mirrors `BusinessListing` |

> **Business references carry NO foreign key. This is not an oversight.**
> NCDA runs a *fork* of the business directory (`ncda_business_listings`); the generic module uses `business_listings`. A hard FK to either table makes the other unrecordable. Every business reference in this feature — here, in `company_claims`, and in `medicine_claims` — therefore uses the pair `(<x>_business_id unsignedBigInteger, <x>_business_source varchar(64))`, indexed together, with **no FK constraint**, always resolved through `BusinessSourceResolver`.
> This follows the `availability_submissions` precedent, the one table in the repo that already got this right. It is also precisely why `ProductListing` — which hardcodes an FK to the generic table — cannot be reused for claims.
> *(Corrected 2026-07-14 after Track C caught the original spec's impossible FK.)*

Remove reliance on `form_id` / `pack_size_id` (superseded by `medicine_prices.unit_id` + `qty`). Columns are dropped after migration.

**Required on member submission:** `generic_id`, `name`, `strength`, and an **MRP** price row. Everything else nullable.

`generic_id` becomes effectively required for member-submitted brands (admin may still create orphans) — a brand without a generic has no clinical data and no place in the taxonomy.

### 5.5 Companies

Companies are seeded from DIMS (258) and remain admin-addable. **A company does not require a business.** Most companies in the catalog will never have one.

The identity link to a business (see §6.2) is the **unconstrained pair**, same as everywhere else — a bare id cannot say *which* directory table it points at:

```
business_listing_id      unsignedBigInteger NULL   -- NO FK constraint
business_listing_source  varchar(64) NULL          -- 'ncda_business_listings' | 'business_listings'
unique (business_listing_id, business_listing_source)   -- one business → at most one company
```

> **OWNERSHIP: Track D adds these two columns, not Track C.** The columns exist solely to serve the claim flow and `CompanyClaimService::approve()` is their only writer, so the migration, the columns and the service ship together in one track. Track C owns everything else on `companies` (DIMS seeding, the model, admin CRUD).
> *(Corrected 2026-07-14 — the original spec put the column in §5.5/Track C while §6.3/Track D wrote it, which would have produced two migrations for the same columns.)*

---

## 6. Layer 3 — Market (roles, claims, gates)

### 6.1 Business categories = trade roles

Roles ride on the **existing** `business_categories` / `ncda_business_categories` table and the **existing single** `business_listings.category_id` FK. No new pivot, no new role table.

**Fixed, seeded, undeletable** (model + UI guard):

1. Manufacturer
2. Importer
3. Wholesaler / Supplier
4. Retailer

Plus admin-addable **optional** categories (deletable), and a permanent **Others** fallback that orphaned listings reassign to on category delete.

**One category per business.** (Decided 2026-07-14. An importer who also wholesales must pick one; if this bites, the fix is a pivot — deliberately deferred.)

### 6.2 Non-member businesses

**Any registered user may own a business listing.** Membership is not required.

> ### ⚠️ THE ORIGINAL VERSION OF THIS SECTION WAS FALSE AND DANGEROUS
>
> It said: *"drop the `EnsureMember` middleware from the business-listing routes."*
>
> **`ensure.member` is applied to ZERO business-listing routes.** It guards the **membership and payment routes** — renewal, documents, payments (`routes/tenant-api.php:682`). Following that instruction would have **stripped authentication from the payment endpoints**, and every test would still have been green, because nothing asserts "this route is still protected."
>
> Caught by Track D on 2026-07-14, by checking the premise instead of executing the instruction.
>
> **No route middleware changes. None were ever needed.**

**Non-member ownership already works in code.** The real gate is `RegistrationEligibilityResolver` — settings-driven, defaulting to `both` (open to members and non-members alike). Ownership authorization is, as before, the ownership Policy (`user_id === listing.user_id`).

> **OPS ACTION (data, not code):** verify NCDA's `ncda_business_directory.registration_eligibility` AppSetting is not `members`. If it is, the entire contributor flow is dead on arrival for exactly the non-member manufacturers and importers this feature exists to serve. This is a tenant admin's setting; do not override it silently — confirm with the tenant.

**Lesson, recorded deliberately:** a spec instruction naming a specific file, middleware and route is *a claim to be verified*, not a command to be executed. Confident, specific and wrong is the shape of instruction that gets followed.

### 6.3 Two claims — distinct verbs, distinct tables

| | Claim | Meaning | Grants |
|---|---|---|---|
| **`company_claims`** | "this business **IS** Magnus Pharma" | identity | right to add/edit brands under that company |
| **`medicine_claims`** | "this business **SELLS** Lukast 4mg" | supply | appears as a supplier; may set own price |

**`company_claims`** — NEW.

```
id                  bigint pk
company_id          FK → companies, cascadeOnDelete
business_listing_id FK nullable (resolved via BusinessSource, see 6.5)
business_source     varchar(64)   -- 'ncda_business_listings' | 'business_listings'
status              enum('pending','approved','rejected','revoked')
submitted_at, approved_at/by, rejected_at/by, reject_reason, revoked_at/by
unique (company_id) where status = approved   -- one company → at most one business
timestamps
```

On approve → `companies.business_listing_id` is set. **Admin may also link directly from the panel, bypassing the queue.**

**`medicine_claims`** — NEW.

```
id                  bigint pk
medicine_id         FK → medicines, cascadeOnDelete
business_listing_id FK
business_source     varchar(64)
is_available        bool default 1
own_price_npr       decimal(12,2) NULL   -- supplier's own rate, optional
own_price_tier_id   FK → price_tiers NULL
status              enum('pending','approved','rejected','revoked')
unique (medicine_id, business_listing_id, business_source)
timestamps + moderation columns
```

Moderation behaviour is **Settings-driven** (§7.2) — auto-approve or queue, per business category.

### 6.4 Moderation skeleton — reuse, do not reinvent

Every contribution and claim uses the codebase's existing, four-times-repeated pattern:

> owner submits (own `user_id`) → row starts `pending` → a dedicated `*Service` class approves/rejects → a `*AuditLog` row is written on **every** transition → a `*Submitted`/`*Approved`/`*Rejected` event fires → a listener notifies.
> Owner side gated by an **ownership Policy**; admin side by `admin.permission:*` middleware.

Reference implementations: `BusinessListing` + `ListingService`, `ProductListing` + `ProductListingService`, `AvailabilitySubmission` + `AvailabilitySubmissionService`.

New: `MedicineSubmissionService`, `CompanyClaimService`, `MedicineClaimService`, each with a matching `MedicineCatalogAuditLog`.

### 6.5 Business-source adapter — mandatory

NCDA runs a **fork** of the business directory (`ncda_business_listings`, module `ncda_business_directory`). The generic `business_listings` table is a different table.

All claim/contribution code MUST resolve the caller's business through the existing adapter:

```php
app(App\Support\Availability\BusinessSourceResolver::class)
    ->for($key)              // INSTANCE method, not static
    ->forUser($userId);      // : ?BusinessRef
```

Do **not** hardcode either table. (This is exactly why `ProductListing` — which binds only to the generic table — cannot be reused here.)

The adapter is extended to also expose the business's **category** so gates can be evaluated:

```php
BusinessRef { id, name, location, categorySlug }
```

---

## 7. Settings

One page, no sub-tabs, five sections. Stored via the existing `AppSetting` / `Settings::get()` cached-read pattern (write with `AppSetting::updateValue` + `Settings::flushCache()`; there is no `Settings::set()`).

### 7.1 Capability matrix

Rows = the 4 fixed business categories (+ any optional ones). Columns = capabilities. Checkboxes.

| | Submit medicines | Claim medicines | Claim company |
|---|---|---|---|
| Manufacturer | ✅ | | ✅ |
| Importer | ✅ | ✅ | ✅ |
| Wholesaler / Supplier | | ✅ | |
| Retailer | | ✅ | |

(Defaults shown; NCDA edits freely.)

### 7.2 Moderation

Per capability: **queue for approval** or **publish instantly**.

Defaults: brand submissions → queue. Company claims → queue (always; not overridable). Medicine claims → configurable per category.

### 7.3 Public visibility

On/off switches for anonymous (not-logged-in) visitors:

- Generic drug library
- Definitions / terminology page
- Brands under each generic
- Company pages
- **Supplier contact directory** — and, separately, whether **phone numbers** are shown to anonymous visitors or require login.

### 7.4 Communication matrix

Who may message whom, across the business hierarchy. Rows = sender category, columns = recipient category. The existing chat system is the transport; this gates it.

| sender → recipient | Manufacturer | Importer | Wholesaler | Retailer |
|---|---|---|---|---|
| Manufacturer | | ✅ | ✅ | |
| Importer | ✅ | | ✅ | |
| Wholesaler | | ✅ | | ✅ |
| Retailer | ✅ | ✅ | ✅ | |

(Defaults shown. The matrix is symmetric-by-default but independently editable in both directions.)

### 7.5 Catalog defaults

- Which price tiers appear by default on the add-brand form.
- Whether members may propose new companies alongside a brand submission.
- Whether a generic is required on brand submission (default: yes for members).

---

## 8. Admin IA — `/admin/medicines`

Three main tabs (row 1), sub-tabs (row 2). Settings has no sub-tabs.

```
GENERICS  │  About · Generics · Classification · Indications · Pregnancy · Import
BRANDS    │  About · Brands · Companies · Units & Tiers · Submissions · Claims · Import
SETTINGS  │  (single page, five sections)
```

- **About** is the first sub-tab of Generics and of Brands: the glossary for that domain, rendered from `definitions`. Every other sub-tab carries a one-line dismissible explainer strip linking back to About.
- **Submissions** — the moderation queue: pending brands + pending company claims.
- **Claims** — medicine claims list; admin can revoke.

### 8.1 Mechanics (reuse existing patterns)

- Row 1: `MedicinesPage::$tab` — a `#[Url]` string + `switchTab()`, server-side `wire:click`. Already exists.
- Row 2: copy `App\Livewire\Admin\BusinessDirectory\FieldsConfig::$subTab` / `setSubTab()` — identical mechanics, one level down. Add a second `#[Url]` property `subTab` on `MedicinesPage`.
- **The route regex must be updated.** `routes/tenant-web.php` whitelists tab names: `->where('tab', 'overview|medicines|generics|...')`. Renaming tabs without updating it silently 404s.
- Entity editors stay **full-page** (`->layout('layouts.dashboard')`, own routes). They are not converted to inline panels — that would be churn with no user-visible gain.

### 8.2 `<x-admin.combobox>` — NEW shared component

No combobox exists in the codebase today. `MedicineForm` uses plain `<select>`s that require the lookup row to already exist — so an admin must leave the form, go create a Unit, and come back.

Generalize the pattern already hand-rolled in `QuickAddMedicine`'s company picker (debounced search → dropdown → pick → chip, **plus inline "＋ Create"**) into a reusable Livewire-backed Blade component, parameterized by model + search service.

Used for: `company_id`, `generic_id`, `unit_id`, business category. This is the single change that fixes data-entry friction everywhere at once.

### 8.3 Permissions

Existing: `medicines.manage`, `medicines.import`.
NEW: `medicines.moderate` (approve/reject submissions and claims), `medicines.settings` (edit the Settings tab).

Register in `MedicinePermissionsSeeder`. Note the fleet rule: a new module/permission needs `setInstalled` + `<key>.*` perms + `module_sector` — and `deploy.sh` skips `ModuleSectorSeeder`, so permissions must be seeded explicitly.

---

## 9. Public web

Route order matters: `/medicines/definitions` and any other static path **must be registered before the existing `/medicines/{slug}` catch-all** or it will be swallowed as a slug.

| Page | Route | Content |
|---|---|---|
| Library | `/medicines` | **Generic-first.** Search + filter across 1,853 generics. (Today it is brand-first against an empty table — this flips.) |
| Generic detail | `/medicines/generics/{slug}` | Full clinical payload + therapeutic classes + indications + pregnancy category + **brands under this generic** |
| Brand detail | `/medicines/{slug}` | Brand + company + prices + **suppliers who stock it** |
| Company | `/medicines/companies/{slug}` | If linked → the business profile. If unlinked → the company's full medicine list. |
| **Definitions** | `/medicines/definitions` | NEW. The 16-term glossary, grouped, ladder ordered 1–5. |
| Suppliers | `/medicines/{slug}/suppliers` | Who stocks it. Contact visibility per Settings §7.3. |

**Constraints:**
- **Public pages have no Alpine.js** (the public layout ships only `@vite(app.js)`; Alpine boots via Livewire, and public pages render no Livewire). The glossary accordion must be CSS-only `<details>/<summary>` or a vanilla-JS module added to `app.js` — the same way `forms-public.js` and `availability-public.js` do it.
- **`@push('head')` from the body is dropped** — the head stack flushes before `<body>`. Any `<style>` goes inline in the body or into `@push('scripts')`.
- Menu: **one entry in `MenuTree::defaultTree()` + one in `MenuTree::pageKeyRoute()`.** Both `NavLinkResolver::navbar()` and `Footer::render()` read from `MenuTree` via `reconcileModuleDefaults()`, so the page surfaces in both automatically. (Older guidance to hand-edit both resolvers is stale — but verify nav *and* footer after the change, since they are two call sites.)

---

## 10. API contract (frozen — mobile builds against this)

All under `/api/v1/`, module-gated `module:medicines`. Envelope: `ApiResponse::success($data, $meta)`; lists return `data.items` + `meta.cursors`.

**Public (no auth):**
```
GET  medicines/meta                      → units, tiers, pregnancy categories, systems tree
GET  medicines/definitions               → 16 terms, grouped
GET  medicines/generics                  → paginated; ?q= ?therapeutic_id= ?systemic_id=
GET  medicines/generics/{slug}           → clinical detail + brands
GET  medicines/brands                    → paginated; ?q= ?generic= ?company=
GET  medicines/brands/{slug}             → detail + prices + supplier count
GET  medicines/companies                 → paginated
GET  medicines/companies/{slug}          → detail + medicines + linked business (if any)
GET  medicines/brands/{slug}/suppliers   → suppliers; contacts redacted per Settings
```

> **⚠️ CORRECTED 2026-07-14.** This section originally froze `?therapeutic=` / `?system=`. **I invented those names; they were never real.** The shipped API uses **`?therapeutic_id=` / `?systemic_id=`**, and the NCDA app in production already sends them — renaming server-side would break a live app. **The shipped names win; the spec was wrong.** Caught by the Track A reviewer noticing that the code and the "frozen" contract disagreed, while Mobile was actively building against the contract.
>
> This is the precise failure the parallel web/mobile build exists to surface: a contract is only frozen if it was true when you froze it.

**Response-shape notes that a client must handle:**
- `therapeutics[]` is an **array** — a generic may have up to 5 classes, and **212 have zero**. (The old scalar `therapeutic` / `therapeutic_name` keep their exact existing shape; no breaking change.)
- `pregnancy_category` **may be null** (2 generics reference a DIMS id that doesn't exist), and its `code` may be the literal string **`"Not Classified"`** — a **real grade carried by 568 generics**, not an absence. Do not render it as "no data".
- Contra-indications are **prose only** (`contra_indication_text`). DIMS ships no structured contra-indication list.

**Authenticated (`auth:sanctum`):**
```
GET    me/medicines/capabilities         → what my business may do (resolved gate matrix)
POST   me/medicines/brands               → submit a brand (generic_id, name, strength, prices[], company_id)
GET    me/medicines/brands               → my submissions + statuses
PATCH  me/medicines/brands/{id}          → edit while pending/rejected
POST   me/medicines/company-claims       → claim a company
GET    me/medicines/claims               → my medicine claims
POST   me/medicines/claims               → claim a medicine (medicine_id, own_price?, is_available)
PATCH  me/medicines/claims/{id}          → update price / availability
DELETE me/medicines/claims/{id}          → unclaim
```

**Every endpoint here must be added to `ApiEndpointDescriptionsSeeder` in the same commit.** Non-negotiable repo convention.

> ## 🔴 §10 IS ADDITIVE. IT IS NOT AN EXHAUSTIVE API DESCRIPTION. DO NOT DELETE WHAT IT OMITS.
>
> **`GET /api/v1/medicines/search` is NOT listed above and MUST BE PRESERVED.** The **ADR** and **Recall** modules — both live in production — use it via the mobile app's `MedicinePickerSheet`. Removing it breaks two shipped features.
>
> Found by the Mobile agent, because it is the only participant that *calls* the API rather than describing it. Nothing in the web codebase would have revealed this.
>
> **Rule: before removing ANY `/api/v1/*` endpoint in this effort, grep the mobile clients.** A spec section that lists endpoints reads like a complete description of the API. It isn't one.

---

## Appendix B — The wire contract Wave 2 MUST implement

Frozen 2026-07-14 against what the mobile client **actually consumes** (it is built and on-device). Where the client currently tolerates several shapes, **Wave 2 must emit exactly the one named here**, and Mobile then drops its defensive parsing. Ambiguity tolerated in a client is ambiguity that rots.

**Envelope:** lists = `data.items` + `meta.cursors.{next,prev}` (per repo convention).

### Decisions on the seven questions Mobile had to guess

| # | Question | **Ruling** |
|---|---|---|
| 1 | Keep `medicines/search`? | **KEEP. Non-negotiable** — ADR + Recall depend on it. Do not migrate them. |
| 2 | Brand filters | **`?generic_id=` / `?company_id=` (int)** — matches the shipped `?therapeutic_id=` convention. Mobile's inference was right. |
| 3 | `definitions` shape | **flat `items[]`**, each row carrying `group`, `level`, `sort_order`. Matches the `data.items` envelope; the client groups. |
| 4 | Supplier redaction signal | **One spelling only:** `meta.contacts_redacted` (bool) and `meta.contacts_require_login` (bool). When redacted, rows **omit** `phone` and `email` entirely. Delete the other five spellings. |
| 5 | `capabilities` shape | **Flat, `can_`-prefixed:** `{ can_submit_medicines, can_claim_medicines, can_claim_company, business: {id,name,category_slug,category_label}, moderation: { brands: "queue"\|"instant", claims: "queue"\|"instant" } }` |
| 6 | Does `meta`'s systems tree embed therapeutics? | **Yes** — `systems[].children[]↻` with `therapeutics[]` at each node. One call for the whole browse tree. |
| 7 | Key names | Generic detail → **`brands[]`** (not `medicines[]`). Brand list → **`mrp` yes**. Generic list → **`brand_count` yes**. |

### Two behavioural contracts the client depends on

- **`GET me/medicines/capabilities` → `401/403/404` means "no capabilities"**, and the client **hides** those surfaces rather than showing an error. `500` is a real error. Do not return 500 for "this user has no business".
- **`price_npr` / `mrp` / `own_price_npr` must parse from string OR number.** Laravel casts `decimal` to **string**. This is the single likeliest client crash in the whole feature.

### Wave-2 API-shape rules the client's parser forces (from the Mobile adversarial review, 2026-07-14)

- **Generic LIST `pregnancy_category` must be a string code, a nested object with `code`, or `null` — NEVER a bare integer FK id.** The client's list parser casts it as `String?`; a bare int (`5`) throws a `TypeError` inside the list `_guard` and **the entire generics list fails to load**, not one row. (`null` is also correct for the 2 generics that reference a nonexistent DIMS pregnancy id.) The *detail* endpoint is null-guarded and safe; only the list is fragile.
- **Supplier redaction is LIST-LEVEL only** (decision #4 above): `meta.contacts_redacted` / `meta.contacts_require_login`, rows **omit** `phone`/`email`. Do NOT re-introduce any per-row redaction flag — the client was corrected to read the meta verdict, and a stray per-row flag would reopen the "No contact on file" vs "log in to view" mislabel.

### Also required
`GET meta/config` must expose **`modules.medicines`** (bool) — it gates the You-tab tile.

---

## 11. Mobile (NCDA app — `apps/ncda`)

Builds **in parallel** against the frozen contract in §10, so the app ships when the web does.

Four surfaces:

1. **Browse generic library** — search, clinical detail, therapeutic tree. Read-only, mirrors public web.
2. **Submit my brand for review** — pick generic → add brand (name, strength, unit+tier prices, MRP required) → submit → see status.
3. **Manage medicines I sell** — claim/unclaim, set own price, toggle availability.
4. **Find suppliers + contact** — search medicine → who stocks it → call/message.

Gated by `GET me/medicines/capabilities`. Surfaces the app cannot use are hidden, not disabled.

Note the known trap: **IndexedStack tabs fetch once at mount** — claim/submission lists must refetch on resume/focus/pull, or a member will approve something on web and see stale state in the app.

---

## 12. Deliberate overlaps (recorded, not resolved)

**`ProductListing`** already models "a business declares it sells product X" — free-text name, generic `product_categories`, same moderation machine. It binds **only** to `business_listings`, and NCDA runs the fork, so it cannot be reused. `medicine_claims` is the catalog-backed equivalent. They will coexist and someone will ask why there are two. The honest answer: `ProductListing` is the untyped version, and NCDA can't reach it.

**`availability_networks`** is free-text "is this available", driven by an admin-defined form-builder. `medicine_claims` is the structured, catalog-backed answer to the same question. **Availability integration is out of scope here and will be handled in a separate effort.** The claim schema is shaped so it can be absorbed (business-source adapter, `is_available` flag, moderation states all match) rather than fought.

---

## 13. Execution plan

### Wave 0 — foundation (serial; everything depends on it)

Small, mechanical, lands first as one PR so the four Wave-1 tracks never collide on shared files.

- 3-tab + sub-tab shell on `MedicinesPage`, all sub-tab slots stubbed
- Route regex updated for every new tab name
- `<x-admin.combobox>` shared component
- New permission keys (`medicines.moderate`, `medicines.settings`)
- Settings scaffold + `MedicineCatalogSettings` config service (reads/writes via `AppSetting`)
- `dims-data/` copied into `database/seeders/data/dims/`

### Wave 1 — four parallel worktrees

| Track | Branch | Scope |
|---|---|---|
| **A · Reference** | `feature/medicine-catalog-v2-reference` | generics schema deltas, `pregnancy_categories`, `generic_therapeutic` pivot + backfill + consumer updates, `medicines:import-dims` |
| **B · Definitions** | `feature/medicine-catalog-v2-definitions` | `definitions` table + seeder, admin About sub-tabs, public `/medicines/definitions` + MenuTree entry |
| **C · Commercial** | `feature/medicine-catalog-v2-commercial` | `units` (absorbing `medicine_forms` + `pack_sizes`), `price_tiers`, `medicine_prices`, brand status/source, company seeding, combobox-driven entry |
| **D · Market** | `feature/medicine-catalog-v2-market` | fixed business categories, non-member businesses, `company_claims`, `medicine_claims`, capability gates, `BusinessRef.categorySlug` |

### Wave 2

- Moderation queues + Settings UI (needs C + D)
- Public web (needs A + C)
- API + `ApiEndpointDescriptionsSeeder` (needs A + C + D)
- **Mobile** — starts against the frozen §10 contract as soon as Wave 1 begins, not after

### Gates

Every track: own worktree, own branch, explicit-path commits with a branch check chained into the same command, real test suite green, **adversarial review pass before merge**, PR → user approval at the merge/deploy gate → merge → branch + worktree cleanup → `main` fast-forwarded.

---

## 13.1 RELEASE CHECKLIST — silently fatal if skipped

Each of these fails **quietly**. The feature does not error; it just does nothing, and looks broken rather than unconfigured. Work the list.

### Before merge
1. **Collapse the two settings readers** per the `MERGE NOTE` docblocks. `MedicineCatalogSettings` (Foundation) stays the single *key reader*; `CapabilityResolver` (Track D) stays the single *`BusinessRef`-level gate* — it adds the listing-exists and listing-**approved** guards a slug-level API structurally cannot express. Both layers are kept deliberately; the merge only removes D's raw settings reads. Mechanical, no behaviour change.
2. **Regenerate the tenant schema dump ONCE**, after all Wave-1 tracks land: `php artisan tenants:dump-schema`. Never per-track — five branches add migrations and per-PR dumps conflict on every line. Never hand-edit the dump; it breaks new-tenant provisioning.

### After deploy
3. **Trade roles: NO STEP REQUIRED.** ✅
   > **This was originally a required manual command, and that was the wrong design.** NCDA already has the `medicines` module installed, so the module-install listener seeding the four trade roles could never fire for the one tenant that needs them — and it failed silently on *both* sides, because the Settings tab renders the four role slugs from PHP constants regardless of whether the DB rows exist. The admin page would have looked healthy and saveable while every gate was dark.
   >
   > Track D refused the checklist line and **fixed the design**: the roles are now seeded by a **tenant data migration**, which `tenants:migrate` runs on the container entrypoint — reaching every tenant on deploy with no human step. Gated on the module + `only_tenants: ['ncda']` (other tenants no-op), guarded on `tenancy()->initialized` (no-ops in tests), `down()` is a deliberate no-op (rollback would delete roles that live listings point at).
   >
   > `medicines:sync-trade-roles` still exists, demoted to a repair/`--dry-run` tool.
   >
   > **The general rule, now that this bug class has appeared three times in this repo** (cf. `DistrictCodeSeeder`, `ModuleSectorSeeder`): a release-checklist line is not a defense against a documented repeat failure. If a step is required for correctness and can be forgotten, make it structurally unforgettable.
4. **Import the reference layer — WITH A TENANT.**
   > **⚠️ The invocation originally written here did not work.** `php artisan medicines:import-dims` with no tenant runs against the **central** DB (prod sets `DB_DATABASE=fewaoms_central`), and `generics` / `pregnancy_categories` exist **only in the tenant schema**. It dies with `Table 'fewaoms_central.pregnancy_categories' doesn't exist`, exit failure, catalog never populated — the exact "looks dead rather than unconfigured" class this checklist exists to prevent. **My checklist prescribed the failing command.** Caught by the Track A reviewer running it.
   >
   > The command now requires a tenant and refuses to run without one, rather than silently targeting central. Use the form the command's own `--help` gives you; `tenants:run medicines:import-dims --tenants=ncda` also works.

   Idempotent; safe to re-run. Requires `database/seeders/data/dims/` in the deployed tree (it is; Foundation ships it).

   **Caveat the command must state, and you must know:** re-import is additive and non-destructive **for pivots** (admin curation of therapeutic classes and indications survives — this is tested). Whether it overwrites the **7 clinical text columns** (`adult_dose`, `child_dose`, `renal_dose`, `side_effects`, `precautions`, `administration`, `mode_of_action`) depends on the flag you pass — those columns are admin-editable in `GenericForm`, so a blind re-import could otherwise discard a pharmacist's correction to a dosage. Read the command's help before running it on production.
5. **Confirm NCDA's `ncda_business_directory.registration_eligibility` AppSetting is not `members`.** If it is, non-member manufacturers and importers cannot own a business listing, so the contributor flow is dead on arrival for exactly the people it exists to serve. **This is a tenant admin's setting — confirm with the tenant, do not silently override it.**
6. Verify the Settings tab renders and the capability matrix shows the four roles.

### Fleet rule (from prior incidents)
A new module/permission needs `setInstalled` + `<key>.*` permissions + `module_sector` — and **`deploy.sh` skips `ModuleSectorSeeder`**, so permissions must be seeded explicitly. `medicines` is `only_tenants: ['ncda']`, so it bypasses the sector system entirely; the permissions seeder is what matters here.

---

## 14. Testing

- **Importer**: idempotency (run twice → same counts), the recursive system tree, generics with multiple therapeutic classes, generics with null pregnancy category, the duplicate "Indication" definition surviving the seeder.
- **Pivot migration**: backfill preserves every existing `therapeutic_id` as `is_primary`; consumers still filter correctly.
- **Units migration**: no `medicine_forms` / `pack_sizes` data is lost — every row lands in `units` or a `medicine_prices.qty`.
- **Gates**: each capability × each business category × Settings on/off. A retailer must not be able to submit a brand when the matrix says no.
- **Claims**: company claim uniqueness (two businesses cannot both own one company); medicine claim uniqueness per business; revoke.
- **Business-source adapter**: every claim path works on the NCDA fork, not just the generic table.
- **MRP required**: brand submission without an MRP row is rejected.
- Tenant-API tests 404 without tenant context — verify via service tests or a real tenant host, per repo convention.

### 14.1 Two Livewire testing traps that produce FALSE GREENS

Found by the Foundation agent, 2026-07-14. Both silently pass a broken test. Read before writing any Livewire test in this feature.

1. **Child `key()`s are not assertable after a `call()`.** Livewire only echoes child component keys on the *initial* render. `assertSeeHtml('med-overview')` after `->call('switchTab', ...)` passes for the wrong reason. **Fix:** every tab slot renders `data-med-panel="<component>"`; assert on that attribute instead.
2. **`abort()` does not throw inside `Livewire::test()`.** Its `RequestBroker` renders the `HttpException` into a response, so a permission or tamper test that expects a 403 will silently pass even when the guard is absent. **Fix:** exercise the bare component (not through `Livewire::test()`) for authorization assertions.

### 14.1b More false-green traps found during Wave 1

3. **`Livewire::test()` never runs route middleware.** A component test can never prove a route gate exists. Route authorization must be tested over **HTTP**, with a booted tenant.
4. **Nothing asserts "this route is still protected."** The suite cannot catch a *removed* guard. Any change that touches middleware must be reasoned about, not merely tested. (See §6.2 — this is not hypothetical.)

### 14.3 MySQL constraints discovered by running, not reading

- **A generated column over a base column with a CASCADE FK must be `VIRTUAL`, not `STORED`.** MySQL refuses `STORED` with error 1215. (`approved_company_id`.)
- **A self-referencing `restrictOnDelete` FK blocks a bulk delete** (`systemics.parent_id`, error 1451). The tree must be flattened before the delete — relevant to the importer's `--fresh`.
- **`HasOneThrough` + the `:id,name` eager-load shorthand emits an unqualified `SELECT id, name`** and the relation JOINs the pivot → `Column 'id' is ambiguous` (1052). **Anyone eager-loading `primaryTherapeutic` must table-qualify the columns.**

### 14.2 Proving your tests run YOUR code

A worktree shares `web/vendor`, so a test suite can silently execute **main's** code. Every track must run a negative control: break something in your worktree, confirm the suite goes red *with your worktree path in the trace*, revert. A green suite that never touched your code is worse than no suite.

---

## Appendix A — Frozen contracts (Wave 0 output; Wave 2 consumes these)

### A.1 `<x-admin.combobox>`

Backed by `App\Livewire\Admin\Shared\Combobox`; sources registered in `config/combobox.php`. No Alpine — pure Livewire, works anywhere in admin.

```blade
<x-admin.combobox
    source="medicine_company"      {{-- REQUIRED. Alias in config('combobox.sources'), NEVER a model class-string --}}
    wire-model="form.company_id"   {{-- two-way bind into the parent (#[Modelable]); the normal usage --}}
    name="genericPicker"           {{-- optional: event-payload/DOM label when not binding; defaults to wire-model --}}
    :selected="$id"                {{-- optional initial PK; ignored when wire-model is used --}}
    :placeholder="__('Search…')"
    :creatable="true"              {{-- can only switch a creatable source OFF, never on --}}
    :disabled="false"
    :key="null" />                 {{-- defaults to source+target --}}
```

Alternative to `wire-model`: `#[On('combobox-selected')] fn(string $name, int|string|null $value, ?string $label)`.

Behaviour: 300ms debounced server search → dropdown → pick → chip → "Change"; inline "＋ Create new" writes the missing lookup row **through the source's configured service**, so slugs and uniqueness are generated properly.

> `source` is a **config alias, not a class-string, deliberately**: Livewire state is client-tamperable, so accepting a model class would let a caller point the combobox at any table. Unregistered alias → 404. Every source carries a guard + permission, enforced on **both search and create**.

Adding a source (`medicine_unit`, `business_category`, …) is an append-only edit to `config/combobox.php`. The component never changes.

### A.2 Settings keys

Five `app_settings` rows, all `value_json`. Single reader/writer: **`App\Services\Medicines\MedicineCatalogSettings`**. Read via `Settings::get()`; write via `AppSetting::updateValue()` + `Settings::flushCache()`. **There is no `Settings::set()`.**

| Key | Shape |
|---|---|
| `medicines.capabilities` | `{ "<slug>": { submit_medicines, claim_medicines, claim_company } }` |
| `medicines.moderation` | `{ brand_submissions: "queue"\|"instant", company_claims: "queue", medicine_claims: { "<slug>": "queue"\|"instant" } }` |
| `medicines.public_visibility` | `{ generic_library, definitions, brands, companies, supplier_directory, supplier_phone_requires_login }` |
| `medicines.communication` | `{ "<sender_slug>": { "<recipient_slug>": bool } }` |
| `medicines.catalog_defaults` | `{ default_price_tiers: ["mrp", …], members_may_propose_companies, require_generic_on_submission }` |

Category slugs: `manufacturer`, `importer`, `wholesaler-supplier`, `retailer`, `others`.

**Invariants enforced in the reader, not merely the UI:**
- `others` and any **unknown** slug are denied every capability and every message route — **deny by default**.
- `company_claims` moderation is persisted but the reader **forces `queue`** (§7.2: not overridable).
- The communication matrix diagonal (messaging your own category) is **forced false** on write.
- `mrp` can never be removed from `default_price_tiers`.

Getters: `can()`, `capabilitiesFor()`, `moderationFor()`, `autoApproves()`, `mayMessage()`, `isPubliclyVisible()`, `supplierPhoneRequiresLogin()`, `defaultPriceTiers()`.
