# Global Address Capture — Country-Driven Permanent + Temporary Addresses

**Date:** 2026-07-13
**Driver:** Rolpali Sewa Samaj (`rolpali-sewa`) — members are increasingly diaspora, living abroad while holding a Nepali permanent address.
**Scope:** Web **+ API + mobile app**. See §0 — an earlier draft of this spec said "web only, Rolpali has no mobile app." **That was wrong** and is corrected below.
**Shipped as:** a per-tenant, per-membership-type **configurable capability**, defaulting OFF. Rolpali is the first adopter; any tenant can enable it from Membership Settings without a code change.

---

## 0. Correction + verified ground truth (read this first)

An earlier draft asserted Rolpali had no mobile app, based on a filesystem sweep of `fewaoms_clients_apps/`. **The sweep was accurate; the conclusion was false.** The repo exists on GitHub and was simply never cloned. *Absence of a directory is not absence of a repo.*

**Verified facts (2026-07-13, against production):**

| Fact | Value | How verified |
|---|---|---|
| Tenant id | `rolpali-sewa` | prod central DB |
| **App repo** | `fewatechnologies/fewaoms_saas_clients_rolpali_sewa_samaj` (private, 30 commits, pushed 2026-07-12) | `gh search repos` |
| **App base URL** | **`https://rolpalisewasamaj.org.np`** — answers **HTTP/2 200, no redirect** | `curl -sI` from the VPS |
| **Do NOT use** | `rolpalisewa.fewaoms.com` — answers **HTTP/2 301** | `curl -sI` from the VPS |
| Sub-organisations | `uae.rolpalisewasamaj.org.np` + `uae.rolpali-sewa.fewaoms.com`, both **live (200)** | prod `domains` table |

**Why the 301 matters.** Dio follows a 301 by re-issuing the request as a **GET, dropping the body**. Shipping `rolpalisewa.fewaoms.com` in the binary would make every membership-application POST silently submit empty. The Sanakishan `tenant_constants.dart` already documents this exact hazard. The custom domain is the only correct value.

**Why the UAE suborg matters.** Rolpali is **already running a live Gulf chapter** — the diaspora requirement driving this feature is not hypothetical, it is in production today, with members entering foreign addresses into a Nepal-only form. This is the strongest possible justification for the design.

**State of the app fork.** `fewaoms_clients_apps/rolpali/` is an **unconfigured fork of the Sanakishan (skkss) app**: `TenantConstants.slug` is still `'skkss'` and all three base URLs still point at `sanakisangonaha.org.np`. Its `membership_application` feature collects **no location or address of any kind** (no province/district/ward/country anywhere). Version is `1.0.0+1` — unreleased. **An APK built from it today would be a "Rolpali" app talking to Sanakishan's backend.** Rebranding it is therefore a hard prerequisite (Phase 0), not a nice-to-have.

**Owner decisions recorded:** ship web **and** API in this effort (apps consume it immediately, since Rolpali's app now must exist); rebrand the fork as part of this effort; strict server-side validation of a required address, paired with an admin warning at config time and a minimum-app-version signal so an out-of-date app prompts the member to update rather than submitting a broken application.

---

## 1. Problem

Rolpali needs to accept members **across the globe**. Today the platform can only express a single, Nepal-shaped address, and it does so three incompatible ways:

| Mechanism | Where | Shape |
|---|---|---|
| Structured FK triple | `members.province_id / district_id / local_level_id`, same on `membership_requests` | Nepal-only, 3 tiers, no ward, no country. Feeds the district choropleth + `LocationAnalytics`. |
| Free-text column | `users.user_address`, `membership_requests.user_address` | One line of text. Rolpali's *current* address lives here. |
| Custom registration field | `registration_fields` → `custom_field_values` | Rolpali's `permanent_address` is a plain **text** field; `current_address` ("Temporary Address" / अस्थायी ठेगाना) likewise. |

None of them has a country. There is **no `countries` table and no country handling anywhere in the codebase** (verified: zero hits for `country_code`, `iso_3166`, `phone_code`; the only `country` column is `companies.country`, an unrelated Medicines-module field).

We need:

1. A **country picker** on the address.
2. **Two** addresses per member — **permanent** and **temporary/current**.
3. Fields that are **dynamic per country** — Nepal drills Province → District → Local level → Ward; the UAE asks for an Emirate; Japan asks postal-code-first and calls it a Prefecture; Qatar has no postal system at all.
4. **Zero effect** on the other 27 tenants and on the four Flutter apps.

Both addresses must be country-driven. Permanent merely *defaults* to Nepal; it must be able to be any country.

---

## 2. Architecture — one component, two drivers

A single `AddressSchema` abstraction resolves a country code to an **ordered list of field specs**. That one list then drives rendering, validation, and formatting. Adding a country changes no code.

```
AddressSchemaResolver::for('NP')  →  NepalAddressDriver   (our DB)
AddressSchemaResolver::for('AE')  →  IntlAddressDriver    (commerceguys/addressing)
AddressSchemaResolver::for('QA')  →  IntlAddressDriver
```

### 2.1 `App\Support\Address`

```
AddressFieldSpec        { key, label, type: select|text|number, required, options?, depends_on?, validation }
AddressSchema           ordered AddressFieldSpec[] + country_code + country_name
AddressSchemaResolver   ::for(string $cc): AddressSchema        — picks the driver
  ├── NepalAddressDriver
  └── IntlAddressDriver
AddressFormatter        ::format(Address): string               — the flattened human-readable line
AddressValidator        ::rules(string $cc, string $prefix): array
CountryRepository       ::all(): list of {code, name_en, name_ne?} for the picker
```

**`NepalAddressDriver`** reads the existing tables — `provinces`, `districts`, `local_levels` — and emits:

| key | type | source | required |
|---|---|---|---|
| `province_id` | select | `provinces` where `is_active` | yes |
| `district_id` | select | `districts` where `province_id = :province_id` | yes |
| `local_level_id` | select | `local_levels` where `district_id = :district_id` | yes |
| `ward` | number/select | see §2.3 | yes |
| `address_line1` | text | — (label: "Tole / Street") | no |

**`IntlAddressDriver`** wraps `commerceguys/addressing`, mapping its metadata onto the same `AddressFieldSpec` contract:

- field set + **order** from `AddressFormatRepository::get($cc)->getFormat()`
- labels from the library's `administrative_area_type` / `locality_type` / `postal_code_type` (→ "Emirate", "Prefecture", "State", "County", "PIN Code")
- `required` from the library's `required_fields`
- postal validation from `postal_code_pattern`
- `select` options where `SubdivisionRepository` has data (IN, AE, US, CA, KR, JP, MY, AU, IT, ES, BR, CN, …); otherwise a plain text input

**Nepal must not use `IntlAddressDriver`.** The library has **no `NP` subdivision data** and its Nepal format is only `addressLine1 / addressLine2 / locality postalCode` — no province, no district. Nepal's richness comes from our own tables. This asymmetry is the whole reason for two drivers.

### 2.2 Dependency

`composer require commerceguys/addressing` — 3.9 MB in `vendor/` (386 KB compressed) against a current 105 MB vendor. Subdivision JSON is lazy-loaded per country, so runtime cost is a few KB.

### 2.3 Ward — the tier that does not exist yet

Nepali wards are **numbered** 1..N per local level. The existing `areas` table (commented "wards, toles, etc.") is **free-text-named and entirely unwired** — no API, no validation, no renderer, no seeder. **Do not reuse it.**

Instead: add a nullable `local_levels.ward_count` (unsignedTinyInteger).

- `ward_count` set → ward renders as a `select` of 1..`ward_count`.
- `ward_count` null → ward renders as a `number` input, validated `min:1 max:35`.

This ships ward **without blocking on a ward-count seeding project**. Backfilling `ward_count` later upgrades the UI automatically, with no code change.

---

## 3. Data model — new `addresses` table (tenant DB)

Polymorphic, one row per `(subject, kind)`.

```php
Schema::create('addresses', function (Blueprint $t) {
    $t->id();
    $t->morphs('addressable');                       // MembershipRequest | Member | User
    $t->enum('kind', ['permanent', 'temporary']);
    $t->char('country_code', 2);                     // ISO-3166-1 alpha-2

    // Nepal tier — real FKs, nullable
    $t->foreignId('province_id')->nullable()->constrained('provinces')->nullOnDelete();
    $t->foreignId('district_id')->nullable()->constrained('districts')->nullOnDelete();
    $t->foreignId('local_level_id')->nullable()->constrained('local_levels')->nullOnDelete();
    $t->unsignedSmallInteger('ward')->nullable();

    // International tier — libaddressinput field names, nullable
    $t->string('administrative_area')->nullable();   // state / emirate / prefecture / county
    $t->string('locality')->nullable();              // city
    $t->string('dependent_locality')->nullable();
    $t->string('postal_code')->nullable();
    $t->string('address_line1')->nullable();         // also Nepal's "Tole / Street"
    $t->string('address_line2')->nullable();

    $t->text('formatted')->nullable();               // materialised flatten — see §5
    $t->timestamps();

    $t->unique(['addressable_type', 'addressable_id', 'kind']);
    $t->index(['country_code', 'district_id']);
});
```

Both tiers live on one table, both nullable. A Nepal address fills the left half; a Qatari address fills the right half.

**Why a table and not JSON in `custom_field_values`:** the JSON route would force us to widen the shared `location` registration-field type — the exact code path used by every tenant and read by four Flutter apps. A dedicated table means the shared registration/location machinery receives a **zero-line diff**. See §8.

Second migration: `local_levels.ward_count` (nullable) per §2.3. No existing column is altered anywhere.

---

## 4. Configuration — per tenant, per membership type

New keys in `config/settings.php`, defaulting so that **absent ⇒ exactly today's behaviour**:

```php
'membership' => [
    // … existing keys, incl. require_location
    'address' => [
        'enabled'   => false,                        // master gate
        'permanent' => [
            'enabled'             => true,
            'required'            => true,
            'default_country'     => 'NP',
            'membership_type_ids' => [],             // [] = all types
        ],
        'temporary' => [
            'enabled'             => true,
            'required'            => false,
            'default_country'     => null,           // force an explicit pick
            'membership_type_ids' => [],
        ],
    ],
],
```

Read via `Settings::get('membership.address.…')`. Values are rows in the tenant's **own** `app_settings` table, so isolation is structural — no `only_tenants` array, no sector gate, no hardcoded slug. Other tenants never enter the new code path.

Managed from the existing `App\Livewire\Admin\Settings\MembershipSettings` screen: a new "Addresses" section with the master toggle, per-address enable/require, default country, and a membership-type multi-select.

**Rolpali's configuration:**

| Setting | Value |
|---|---|
| `enabled` | `true` |
| `permanent.membership_type_ids` | `[<नयाँ दर्ता / New Registration>]` |
| `permanent.default_country` | `NP`, required |
| `temporary.membership_type_ids` | `[<नयाँ दर्ता>, <नवीकरण / Renewal>]` |
| `temporary.default_country` | `null`, optional |
| `membership.require_location` | `false` — now redundant, see §6 |

Permanent address is deliberately **absent from Renewal**: a renewing member's permanent address is already on file. This requirement is carried over from the abandoned `feature/rolpali-permanent-address` test suite, which asserted exactly this.

---

## 5. The ID-card regression (mandatory, not optional)

Rolpali's live `institutional-portrait-v2` layout prints `{{permanent_address}}` and `{{temporary_address}}`. Those resolve through `IssueService::resolveCustomField()`, which requires **`is_scalar($value)`**. The moment an address becomes structured, that check fails and **Rolpali's own ID cards silently print blank.**

**Fix — dual-write.** On every `Address` save, write the `formatted` string back into the legacy text custom fields the ID-card template maps to.

- **CORRECTED 2026-07-14 (post-PR #289 — the codes below are now VERIFIED, not "expected").** The template's `options_json.fields` slot map (defaulted by `TenantIdCard::defaultFieldSlotMap()`) binds **both** tokens to a custom field:
  - `{{permanent_address}}` → `custom:permanent_address`
  - `{{temporary_address}}` → `custom:temporary_address`
  Until PR #289 the temporary slot was `column:latestMembershipRequest.user_address` (a real COLUMN). #289 ("Remove legacy store fields from membership") **dropped that column**, promoted the legacy `user_address` RegistrationField to code `temporary_address` (preserving its id, so its normalized field-value rows survived), and repointed every template version to `custom:temporary_address`. **Both kinds are custom fields now; there is no legacy column for either.** `current_address` survives ONLY as an inbound alias in `FormSubmissionMembershipImporter` (`'current_address' => 'temporary_address'`) — never write to it. The dual-write therefore targets `custom_field_values['permanent_address']` and `custom_field_values['temporary_address']` (plus the matching normalized `membership_request_field_values` rows, update-only).
- Result: `IssueService` keeps resolving a plain string, the **SVG template needs no change at all**, and `RegistrationFieldRenderer` on the You-page keeps working.

**Gate:** a regression test that issues a Rolpali card for a member with a structured address and asserts both address lines render non-empty.

Formatting rules:

- **Nepal:** `Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal` (localised: Nepali names when `app()->getLocale() === 'ne'`).
- **International:** join the library's postal format lines with `, `.

---

## 6. The district map keeps working — by derivation

On save, if the **permanent** address's `country_code === 'NP'`, write its `province_id / district_id / local_level_id` through to the existing triple on `members` **and** `membership_requests`. If it is not Nepal, null the triple.

Consequences:

- `NepalDistrictMap`, `LocationAnalytics`, `LocationAnalyticsService` and the choropleth get **zero code changes**.
- A member whose permanent address is abroad correctly does not appear on the Nepal map.
- `membership.require_location` is switched **off** for Rolpali — otherwise members would be asked their Nepal province/district/local level **twice**, in two different parts of the form.

The triple remains the map's source of truth; the address table becomes its upstream.

---

## 7. Surfaces in scope

| Surface | File(s) | Change |
|---|---|---|
| Public registration wizard | `App\Livewire\Public\RegistrationWizard` | New address step/section, gated on config + membership type. Uses the shared trait + Blade partial. |
| Admin member create | `App\Livewire\Admin\Membership\MemberCreate` | Same component. |
| Admin member edit | `App\Livewire\Admin\Membership\MemberForm` | Same component; existing `province/district/local_level` cascade becomes derived (§6), not hand-entered. |
| Member self-service | `App\Livewire\User\ProfileCompletion`, `App\Livewire\User\Profile\Form` | View + edit own addresses. |
| ID card | `App\Services\IdCards\IssueService` | Dual-write flattener (§5). No template change. |
| CSV export | `App\Livewire\Admin\Membership\MemberTable::export()` | New columns — Permanent Address, Permanent Country, Permanent District, Temporary Address, Temporary Country — **only when address capture is enabled**; otherwise byte-identical CSV. |
| Membership Settings | `App\Livewire\Admin\Settings\MembershipSettings` | The "Addresses" config section (§4). |

### 7.1 Rendering

Public pages have **no Alpine.js** (only `@vite(app.js)` is loaded), so the cascade must be **Livewire-driven** with `wire:model.live` and server round-trips on country/tier change — exactly as the existing `components/registration/location-field.blade.php` does.

Implement as a **Livewire trait** — `App\Livewire\Concerns\WithAddressCapture` — mirroring the proven `App\Livewire\Admin\Professionals\Concerns\WithLocationCascade` pattern (per-tier `$search`, reset-on-parent-change hooks, `assertIntegrity()` FK guard). Shared Blade partial `resources/views/components/address/picker.blade.php` renders whatever the resolved `AddressSchema` says, with no knowledge of any specific country.

Four hosts consume the trait; the cascade is implemented **once**.

---

## 8. Isolation contract — what is NOT touched

| Untouched | Why it matters |
|---|---|
| `RegistrationField::FIELD_TYPES`, `LOCATION_LEVELS` | shared type system, all 28 tenants |
| `resources/views/components/registration/location-field.blade.php` | shared cascade component |
| `RegistrationFieldService::rulesForLocationField()` | shared validator |
| **Existing** `App\Http\Controllers\Api\V1\LocationController` responses (`provinces`, `districts`, `local-levels`) | **response shapes frozen** — consumed by five Flutter apps. New endpoints may be *added* beside them; existing ones must not change shape. |
| `MembershipApplicationService::$legacyFieldMap` | mirrors into `user_address` for **every** tenant |
| `provinces` / `districts` name columns | STORED generated columns (hybrid JSON i18n) — read-only |
| `areas` table | left exactly as-is (§2.3) |

**The API rule is ADDITIVE-ONLY.** §0 changed the scope: the API *does* learn about addresses now. But every existing endpoint keeps its exact current response shape and its exact current request contract. New behaviour arrives only as (a) brand-new endpoints, and (b) **new optional keys** on existing responses. An app built against today's API must continue to work byte-for-byte against tomorrow's — that is the property the reviewer verifies, and it is enforced by contract tests that assert the *old* shape still holds (§10).

Per `web/CLAUDE.md`, every `/api/v1/*` route added here **must** get a matching entry in `database/seeders/ApiEndpointDescriptionsSeeder.php` in the **same commit**, then `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`. Non-negotiable.

### 8.1 API surface (all additive)

| Endpoint | Kind | Returns / accepts |
|---|---|---|
| `GET /api/v1/locations/countries` | **new** | `[{code, name_en, name_ne, is_default}]` for the picker |
| `GET /api/v1/locations/address-schema?country=XX` | **new** | the **ordered `AddressFieldSpec` list** — keys, labels, types, required, validation. This is what makes the app thin: it renders whatever the server says, so a new country needs **no app release**. |
| `GET /api/v1/locations/subdivisions?country=XX&parent=YY` | **new** | subdivision options for non-Nepal countries (Indian states, UAE emirates) — server-driven, not bundled in the binary |
| `GET /api/v1/locations/wards?local_level_id=X` | **new** | ward options (or a min/max range when `ward_count` is null) |
| `GET /api/v1/membership/application/schema` | **extended** | gains an optional `address` block: which kinds are collected, required flags, default country, `min_app_version` |
| `POST /api/v1/membership/application` | **extended** | accepts an optional `addresses: {permanent: {...}, temporary: {...}}` object |
| `GET /api/v1/me/profile` | **extended** | gains an optional `addresses` block (structured + `formatted`) |
| `PATCH /api/v1/me/profile` | **extended** | accepts `addresses` for member self-service edits |

### 8.2 Enforcement when an old app submits (owner-approved)

1. **Server validates strictly.** If a tenant requires a permanent address, a submission without one is rejected with a clear, localised field error. "Required" means required.
2. **`min_app_version`** is returned in the schema response. An app below it shows an *"update required to continue"* prompt instead of a half-broken form — the member is told what to do, rather than hitting an unfixable validation wall.
3. **Admin guard at config time.** Enabling address capture warns the admin how many members are on the mobile app and that they must update. The failure is surfaced to the admin when they configure, not to a member at submit.

Rolpali is unaffected by (2) and (3) in practice: its app is **unreleased**, so it will ship *with* address support from its very first build.

---

## 9. Data migration for Rolpali

**CORRECTED 2026-07-14 (post-PR #289).** The source of the legacy free text is the request's `custom_field_values`, NOT the dropped `user_address` column:

- **permanent** ← `custom_field_values['permanent_address']`
- **temporary** ← `custom_field_values['temporary_address']`  — this is where #289 promoted the old `user_address` free text; the column no longer exists to read from.

The backfill (`php artisan address:backfill --tenant=… [--dry-run]`, `App\Console\Commands\BackfillAddressesCommand`) walks members with a `latestMembershipRequest` and creates `addresses` rows on the **Member** (so the imported address surfaces in the admin edit + self-service pickers, CSV, and You-page):

```
country_code  = 'NP'
address_line1 = <the old free text>
formatted     = <the old free text>       (verbatim — NOT re-formatted)
(everything else NULL)
```

**Idempotent, lossless, non-destructive.** A member who already has an `Address` of a kind is skipped, so a re-run never duplicates and never clobbers a structured address entered since. No attempt is made to parse Nepali free text into district IDs — that would silently mis-assign members on the choropleth. An address whose `province_id` is null is *unstructured*; admins can see and upgrade these on next edit. Legacy custom-field values are left in place.

---

## 10. Tests (the merge gate)

**Unit**
- `AddressSchemaResolver` across `NP, AE, IN, JP, US, GB, QA` and an unknown code — asserting field keys, order, labels ("Emirate", "Prefecture", "County"), and required-ness.
- `AddressFormatter` — Nepal (en + ne) and international.
- `AddressValidator` — postal-code regex accepts/rejects per country; Nepal FK `exists:` rules.
- Ward: `select` when `ward_count` set, `number` + range when null.

**Feature**
- Wizard end-to-end: Nepal permanent + Qatar temporary → asserts one `addresses` row per kind, `formatted` populated, FK triple derived on `membership_requests`.
- Permanent address is **required on New Registration** and **absent from Renewal** (carried over from the old test suite).
- Blank required permanent address blocks submit and creates **no** `MembershipRequest`.
- Admin member create/edit round-trip; You-page edit round-trip.
- CSV export columns present when enabled.

**Regression (the ones that prove the isolation contract)**
- **A tenant without the setting (e.g. NCDA) renders its registration wizard byte-identical to today**, and its `/api/v1/membership/application/schema` response is unchanged.
- **Rolpali's ID card prints both address lines non-empty** for a structured address.
- The district choropleth still counts Rolpali members after derivation.

---

## 11. Build sequence

**Phase 0 — App rebrand (prerequisite, `rolpali` repo).** The fork is still Sanakishan (§0). Point it at Rolpali: `TenantConstants.slug = 'rolpali-sewa'`, all three base URLs → **`https://rolpalisewasamaj.org.np`** (the 200, *not* the 301 subdomain), Android `applicationId` / iOS bundle id, app name, launcher icon + splash, FCM service account. Nothing else in this spec can ship to a device until this lands. `flutter analyze` clean.

**Phase 1 — Web engine (`web` repo).**
1. `composer require commerceguys/addressing`; `App\Support\Address\*` + `CountryRepository`; unit tests. **No UI yet.**
2. Migrations: `addresses`, `local_levels.ward_count`. `Address` model + `HasAddresses` trait.
3. `AddressService` — save, derive FK triple (§6), dual-write flatten (§5).
4. Settings keys + `MembershipSettings` UI section (§4), incl. the mobile-members admin warning (§8.2).
5. `WithAddressCapture` trait + `components/address/picker.blade.php`.
6. Wire the four Livewire hosts (§7).
7. ID-card dual-write + regression test (§5).
8. CSV export columns.
9. Rolpali backfill command (§9), idempotent, `--dry-run` first.

**Phase 2 — API (`web` repo, additive-only).**
10. The four new lookup endpoints + three extended endpoints (§8.1), `min_app_version` (§8.2), `ApiEndpointDescriptionsSeeder` entries in the same commit, `apis:sync` run.
11. **Contract tests asserting the OLD response shapes still hold** — the proof that the five existing apps cannot break.

**Phase 3 — App (`rolpali` repo).**
12. A **schema-driven** address widget: fetch `GET /locations/address-schema?country=XX`, render whatever field specs come back, no country logic in Dart. Adding a country later needs no app release.
13. Wire into `membership_application` + `profile_completion`; handle `min_app_version`.
14. `flutter analyze` clean; merge to the app's `main`; build the release APK (from `main`, not a worktree — signing keys are gitignored).

**Ordering.** Phase 1 steps 1–3 are independently testable with no UI. Phase 2 depends on Phase 1's engine. Phase 3 depends on Phase 2 being deployed. Phase 0 runs in parallel with Phase 1 — different repo, no shared files.

**Performance + maintenance (owner-directed).** `commerceguys/addressing` subdivision JSON is lazy-loaded per country and the resolved `AddressSchema` is cached per `(country, locale)` — the lookup endpoints are pure reads and must be HTTP-cacheable. The country list and address schema are served from the API precisely so that **adding a country is a data/config change, never an app release**. That is the maintenance property the whole design is optimising for.

---

## 12. Risks

| Risk | Mitigation |
|---|---|
| ID cards print blank | §5 dual-write + a regression test that renders the real Rolpali card. **The highest-severity risk in this design.** |
| Renewals start demanding a permanent address | Per-membership-type config (§4) + an explicit test. |
| Members asked their Nepal location twice | Derivation (§6) + `require_location = false` for Rolpali. |
| A shared code path gets edited "helpfully" | §8 isolation table; the reviewer's primary job is to confirm the diff touches none of it. |
| Ward blocked on missing data | `ward_count` nullable → number input fallback (§2.3). |
| Free-text addresses mis-parsed onto the map | Backfill does not parse (§9). |
| `commerceguys/addressing` upgrade churn | Pinned; the driver is the only consumer, behind our own `AddressFieldSpec` contract. |

---

## 13. Known limitations (accepted, Phase 1)

Recorded so the next person does not rediscover these as bugs. All were found by
running `commerceguys/addressing` rather than reading it.

### 13.1 `sortingCode` and `addressLine3` are not stored

libaddressinput lists both among a country's fields, but the `addresses` table
(§3) has **no column for either**, so `IntlAddressDriver` deliberately filters
them out. Emitting a field we cannot persist would silently discard what the
member typed.

**What this costs:** France, Côte d'Ivoire and a handful of others use
`sortingCode` for the **CEDEX** delivery code. A French member cannot record one.
`addressLine3` is boilerplate in nearly every country's format and is required by
none, so dropping it costs effectively nothing.

**Accepted because** the `addresses` table is not deployed anywhere yet — adding
`sorting_code` / `address_line3` columns later is a cheap additive migration, and
the driver's `FIELD_KEYS` map is the single place that would change.

### 13.2 The driver also filters `givenName` / `familyName` / `organization`

Not a limitation so much as a correction: libaddressinput models a full postal
label, so it lists the recipient's name among a country's "used fields". We
already know who the member is and have nowhere to store a second copy, so these
are excluded. Without the filter, the address block would ask every member for
their name a second time.

### 13.3 Field order comes from the format string, not `getUsedFields()`

`AddressFormat::getUsedFields()` returns fields in the **enum's declaration
order**, not display order. Both the schema engine and the formatter therefore
parse `getFormat()` for `%token` positions. This is what makes Germany render
`postcode, city` and the USA render `city, state, ZIP` off one engine.

**Corollary — Japan is not postal-code-first.** An earlier draft of this spec
claimed it was. JP's *latin* format (what an en/ne UI renders) ends with the
postal code; postal-code-first is only true of JP's Japanese-script **local**
format (`〒%postalCode …`), which we do not use.

### 13.4 The formatter cannot simply join the library's format lines

A country's format may omit a field we nonetheless hold a value for — the UAE's
format has **no `%locality`**, yet a member may well have "Al Barsha" stored (via
a backfill, or by switching country after saving). The library's own
`DefaultFormatter` **silently drops** it. `AddressFormatter` therefore orders by
the country's format and re-inserts any stored-but-undeclared field at its
canonical outermost-in slot, so no stored data is ever lost from the line the ID
card prints.

### 13.5 Deeper subdivision tiers carry no options at schema time

For a country with `subdivision_depth > 1`, only the **first** tier's options can
be resolved from the country code alone. Deeper tiers declare `dependsOn` and are
filled at render time from the parent's chosen value — the same contract as
Nepal's district → local-level cascade. Phase 2's
`GET /locations/subdivisions?country=XX&parent=YY` is what serves them.

### 13.6 `administrative_area` stores the subdivision CODE

Where libaddressinput has subdivision data, the select's value is its code
(`DU`, not `Dubai`) and that is what lands in the column. `AddressFormatter`
resolves the code back to a localised name, so a card never prints `DU`. Any
future consumer reading `administrative_area` raw must do the same.
