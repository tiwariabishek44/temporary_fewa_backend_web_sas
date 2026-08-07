# Global Address Capture — Phase 1 (Web Engine + UI) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Capture a permanent and a temporary address per member, where the fields are derived from the selected country — Nepal drills Province → District → Local level → Ward off our own tables; every other country is driven by `commerceguys/addressing` metadata — enabled per tenant and per membership type, with zero behaviour change for tenants that don't enable it.

**Architecture:** One `AddressSchema` abstraction resolves a country code to an ordered list of `AddressFieldSpec`s. Two drivers sit behind it (`NepalAddressDriver` reads our DB; `IntlAddressDriver` reads libaddressinput). That single spec list drives rendering, validation and formatting, so adding a country requires no code. Addresses live in a new tenant-DB `addresses` table — deliberately NOT in the shared `registration_fields` `location` type, which every tenant and five Flutter apps read.

**Tech Stack:** Laravel 12, Livewire 3, MySQL (per-tenant DBs via stancl/tenancy), Tailwind 4, `commerceguys/addressing`.

**Spec:** `docs/superpowers/specs/2026-07-13-global-address-capture-design.md` — read it before Task 1.

## Global Constraints

- **Worktree:** `.worktrees/global-address-capture`. **Branch:** `feature/global-address-capture`. Every commit chains `[ "$(git branch --show-current)" = "feature/global-address-capture" ] || { echo ABORT; exit 1; }` in the **same** bash invocation, and stages **explicit paths only** — never `git add -A` or `git add .`.
- **The worktree must have its own `vendor/`.** A worktree that autoloads the shared `web/vendor` runs `main`'s code, not yours, and your tests will silently pass against the wrong source. Run `composer install` inside the worktree. **Never** run `composer dump-autoload` from a worktree against the shared vendor — it repoints `baseDir` and breaks `main`'s autoloader.
- **Isolated test DB — must be MySQL, NOT MariaDB.** Do not run tests against the shared `lak_100`/`lak_101`. **MariaDB will not work**: the hybrid-JSON i18n migrations use `CAST('null' AS JSON)`, which MariaDB rejects (`ERROR 1064 near 'JSON)))) STORED NOT NULL'`) — you will burn time on a migration failure that looks like a code bug. Task 1–3 left a reusable container running:

  ```
  container gac-testdb   mysql:8.0   127.0.0.1:3316   root/root
  databases: gac_100 (central) + gac_101 (tenant)
  config:    phpunit.gac.xml  (in the worktree, deliberately untracked)
  run:       vendor/bin/phpunit -c phpunit.gac.xml tests/Unit/Address tests/Feature/Address
  ```
  **Never** run `migrate:fresh` or `db:wipe` against `fewaoms_central` or any shared DB. Also: run only ONE phpunit process at a time against it — two concurrent runs race on `migrate:fresh` and produce phantom failures.
- **`composer install` needs `--ignore-platform-req=php` on this box.** The committed `composer.lock` pins symfony 8.x (requires PHP **8.4**); the box runs PHP **8.3**, so a plain `composer install` aborts. Escalated to the owner as a repo-level issue — not something to fix here.
- **Do not touch these files** (shared by all 28 tenants and five Flutter apps): `app/Models/RegistrationField.php` (`FIELD_TYPES`, `LOCATION_LEVELS`), `resources/views/components/registration/location-field.blade.php`, `RegistrationFieldService::rulesForLocationField()`, `app/Http/Controllers/Api/V1/LocationController.php`, `MembershipApplicationService::$legacyFieldMap`, the `provinces`/`districts` name columns (STORED generated columns), the `areas` table.
- **No `/api/v1/*` changes in Phase 1.** The API is Phase 2.
- **Public pages have no Alpine.js** — the public layout loads only `@vite(app.js)`. All cascading behaviour must be Livewire (`wire:model.live`), never Alpine.
- **Tenant admin design tokens:** `text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`; sharp edges; no `dark:` variants.
- **Bilingual:** every user-facing label needs `_en` and `_ne`.
- Commit messages end with `Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>`.

## File Structure

| File | Responsibility |
|---|---|
| `app/Support/Address/AddressFieldSpec.php` | One field: key, label, type, required, options, depends_on, rules |
| `app/Support/Address/AddressSchema.php` | Ordered `AddressFieldSpec[]` + country code/name |
| `app/Support/Address/AddressSchemaResolver.php` | `for(cc)` → picks a driver; caches per `(cc, locale)` |
| `app/Support/Address/Drivers/NepalAddressDriver.php` | Province→District→Local level→Ward→Street, off our tables |
| `app/Support/Address/Drivers/IntlAddressDriver.php` | Wraps `commerceguys/addressing` metadata |
| `app/Support/Address/AddressFormatter.php` | `Address` → one human-readable line |
| `app/Support/Address/CountryRepository.php` | The country list for the picker |
| `app/Models/Address.php` | Eloquent model, polymorphic |
| `app/Models/Concerns/HasAddresses.php` | `permanentAddress()` / `temporaryAddress()` on Member, MembershipRequest, User |
| `app/Services/Address/AddressService.php` | Save + derive FK triple + dual-write flatten |
| `app/Support/Address/AddressConfig.php` | Reads the `membership.address.*` settings; the single gate |
| `app/Livewire/Concerns/WithAddressCapture.php` | The Livewire trait all four hosts use |
| `resources/views/components/address/picker.blade.php` | Renders whatever the schema says |

---

### Task 1: The address schema engine (no DB, no UI)

**Files:**
- Create: `app/Support/Address/AddressFieldSpec.php`, `AddressSchema.php`, `AddressSchemaResolver.php`, `Drivers/IntlAddressDriver.php`, `CountryRepository.php`
- Modify: `composer.json`
- Test: `tests/Unit/Address/AddressSchemaResolverTest.php`

**Interfaces:**
- Produces: `AddressSchemaResolver::for(string $countryCode): AddressSchema`; `AddressSchema->fields(): AddressFieldSpec[]`, `->countryCode(): string`; `AddressFieldSpec->key/label/type/required/options/dependsOn/rules`. `type` is one of `select|text|number`. Later tasks depend on these exact names.

- [ ] **Step 1: Install the dependency**

```bash
cd .worktrees/global-address-capture && composer require commerceguys/addressing
```
Expected: adds `commerceguys/addressing` (~3.9 MB). Commit `composer.json` + `composer.lock` only after Task 1 passes.

- [ ] **Step 2: Write the failing test**

> **CORRECTED 2026-07-13 (Task 1 implementer).** This step originally specified
> `test_japan_puts_the_postal_code_first`. **That test can never pass.** JP's
> *latin* format — the one an en/ne UI renders — is
> `%addressLine1 / %locality, %administrativeArea / %postalCode`, i.e. postal code
> **last**. Postal-code-first is only true of JP's Japanese-script *local* format
> (`〒%postalCode …`), which we do not use. 94 countries (DE, AT, BE, …) *do* put
> the postal code before the locality, so the country-driven-order property is
> real — it is just not provable via Japan. Replaced below with assertions that
> are true. See spec §13.3.

```php
// tests/Unit/Address/AddressSchemaResolverTest.php
public function test_uae_uses_the_libaddressinput_label_emirate(): void
{
    $schema = app(AddressSchemaResolver::class)->for('AE');
    $admin  = collect($schema->fields())->firstWhere('key', 'administrative_area');

    $this->assertNotNull($admin);
    $this->assertSame('Emirate', $admin->label);
    $this->assertSame('select', $admin->type, 'AE has subdivision data, so it must be a dropdown.');
    $this->assertContains('Dubai', array_column($admin->options, 'label'));
}

public function test_field_order_is_driven_by_the_country_not_hardcoded(): void
{
    $de = array_column(app(AddressSchemaResolver::class)->for('DE')->fields(), 'key');
    $us = array_column(app(AddressSchemaResolver::class)->for('US')->fields(), 'key');

    // Germany writes the postal code BEFORE the city...
    $this->assertLessThan(array_search('locality', $de, true), array_search('postal_code', $de, true));
    // ...the USA writes it AFTER. Same engine, opposite order.
    $this->assertGreaterThan(array_search('locality', $us, true), array_search('postal_code', $us, true));
}

public function test_japan_is_labelled_prefecture_and_orders_the_postal_code_last(): void
{
    $schema = app(AddressSchemaResolver::class)->for('JP');
    $keys   = array_column($schema->fields(), 'key');

    $this->assertSame('Prefecture', $schema->field('administrative_area')->label);
    $this->assertGreaterThan(array_search('locality', $keys, true), array_search('postal_code', $keys, true));
}

public function test_qatar_has_no_postal_code_and_no_subdivisions(): void
{
    $keys = array_column(app(AddressSchemaResolver::class)->for('QA')->fields(), 'key');
    $this->assertNotContains('postal_code', $keys, 'Qatar genuinely has no postal system.');
}

public function test_an_unknown_country_falls_back_and_does_not_throw(): void
{
    $this->assertNotEmpty(app(AddressSchemaResolver::class)->for('ZZ')->fields());
}

/** libaddressinput models a full postal label, so it lists the recipient's name
 *  among a country's "used fields". We already know who the member is and have
 *  no column for a second copy — the driver MUST filter these out. Spec §13.1/§13.2. */
public function test_it_never_emits_person_or_organisation_name_fields(): void
{
    foreach (['AE', 'JP', 'US', 'GB', 'QA', 'IN'] as $cc) {
        $keys = array_column(app(AddressSchemaResolver::class)->for($cc)->fields(), 'key');

        foreach (['given_name', 'family_name', 'organization', 'sorting_code', 'address_line3'] as $forbidden) {
            $this->assertNotContains($forbidden, $keys, "{$cc} must not expose {$forbidden}.");
        }
    }
}
```

- [ ] **Step 3: Run it, verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Address/AddressSchemaResolverTest.php`
Expected: FAIL — `Class "App\Support\Address\AddressSchemaResolver" not found`.

- [ ] **Step 4: Implement**

`AddressFieldSpec` is a readonly value object. `IntlAddressDriver` maps libaddressinput onto it:

```php
final class IntlAddressDriver
{
    public function __construct(
        private AddressFormatRepositoryInterface $formats,
        private SubdivisionRepositoryInterface $subdivisions,
    ) {}

    public function schema(string $cc): AddressSchema
    {
        $format = $this->formats->get($cc);          // falls back to 'ZZ' for unknown codes
        $required = $format->getRequiredFields();
        $specs = [];

        // CORRECTED: getUsedFields() is in the AddressField ENUM's declaration
        // order, NOT display order. Take the order from the format string itself
        // (strpos of '%'.$field in $format->getFormat()), or Germany renders
        // "city, postcode" and the whole country-driven-order property is lost.
        // Also filter out givenName/familyName/organization/sortingCode/addressLine3
        // — no columns, and we already know the member's name. Spec §13.1-§13.3.
        foreach ($this->orderedFields($format) as $field) {
            $key = $this->keyFor($field);                // AddressField::LOCALITY -> 'locality'
            $opts = $this->subdivisionOptions($cc, $field, $format);

            $specs[] = new AddressFieldSpec(
                key: $key,
                label: $this->label($field, $format),    // 'Emirate' | 'Prefecture' | 'State' | ...
                type: $opts === null ? 'text' : 'select',
                required: in_array($field, $required, true),
                options: $opts ?? [],
                rules: $key === 'postal_code' && $format->getPostalCodePattern()
                    ? ['regex:/^'.$format->getPostalCodePattern().'$/']
                    : [],
            );
        }

        return new AddressSchema($cc, $specs);
    }
}
```
`AddressSchemaResolver::for()` returns `NepalAddressDriver` for `NP` (Task 2) and `IntlAddressDriver` otherwise, memoised per `(cc, locale)` via `Cache::rememberForever`.

**Why Nepal must not use the intl driver:** libaddressinput has **no `NP` subdivision data** — its Nepal format is only `addressLine1 / addressLine2 / locality postalCode`. Verified by inspecting the package. Nepal's richness comes from our own tables.

- [ ] **Step 5: Run tests, verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Address/AddressSchemaResolverTest.php`
Expected: PASS (4 tests).

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/global-address-capture" ] || { echo ABORT; exit 1; }
git add composer.json composer.lock app/Support/Address tests/Unit/Address/AddressSchemaResolverTest.php
git commit -m "feat(address): country-driven address schema engine (intl driver)"
```

---

### Task 2: The Nepal driver + ward tier

**Files:**
- Create: `app/Support/Address/Drivers/NepalAddressDriver.php`, `database/migrations/tenant/2026_07_13_100001_add_ward_count_to_local_levels.php`
- Test: `tests/Unit/Address/NepalAddressDriverTest.php`

**Interfaces:**
- Consumes: `AddressFieldSpec`, `AddressSchema` from Task 1.
- Produces: field keys **exactly** `province_id`, `district_id`, `local_level_id`, `ward`, `address_line1`. Tasks 3–8 depend on these names.

- [ ] **Step 1: Write the failing test**

```php
public function test_nepal_cascade_is_province_district_local_level_ward(): void
{
    $keys = array_column(app(AddressSchemaResolver::class)->for('NP')->fields(), 'key');
    $this->assertSame(
        ['province_id', 'district_id', 'local_level_id', 'ward', 'address_line1'],
        $keys
    );
}

public function test_district_depends_on_province(): void
{
    $district = collect(app(AddressSchemaResolver::class)->for('NP')->fields())
        ->firstWhere('key', 'district_id');
    $this->assertSame('province_id', $district->dependsOn);
}

// CORRECTED: there is NO ProvinceFactory/DistrictFactory/LocalLevelFactory in
// this repo. The established convention is `Province::create([...])` etc. (see
// tests/Unit/Services/Registration/RegistrationFieldServiceLocationTest.php).
// `LocalLevel::create()` works: HasTranslatableJson routes a `name_en` write
// into the canonical JSON base, so the STORED generated column is never written
// to directly. An AddressFactory DOES exist (added in Task 3).
public function test_ward_is_a_select_when_the_local_level_declares_a_ward_count(): void
{
    $ll = LocalLevel::create([
        'district_id' => $this->rolpa->id, 'name_en' => 'Rolpa Municipality', 'ward_count' => 9,
    ]);
    $ward = app(NepalAddressDriver::class)->wardSpec($ll->id);

    $this->assertSame('select', $ward->type);
    $this->assertCount(9, $ward->options);
}

public function test_ward_falls_back_to_a_bounded_number_input_when_ward_count_is_null(): void
{
    $ll = LocalLevel::create([
        'district_id' => $this->rolpa->id, 'name_en' => 'Rolpa Municipality', 'ward_count' => null,
    ]);
    $ward = app(NepalAddressDriver::class)->wardSpec($ll->id);

    $this->assertSame('number', $ward->type);
    $this->assertContains('min:1', $ward->rules);
    $this->assertContains('max:35', $ward->rules);
}
```

- [ ] **Step 2: Run it, verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Address/NepalAddressDriverTest.php`
Expected: FAIL — `NepalAddressDriver` not found / `ward_count` column missing.

- [ ] **Step 3: Migration for the ward tier**

```php
Schema::table('local_levels', function (Blueprint $t) {
    // Nepali wards are NUMBERED 1..N per local level. Nullable: when unknown, the
    // UI falls back to a bounded number input, so ward ships without waiting on a
    // ward-count seeding project. Backfilling this later upgrades the UI for free.
    $t->unsignedTinyInteger('ward_count')->nullable()->after('type');
});
```
`down()` drops the column.

**Do NOT reuse the `areas` table for wards.** It is free-text-*named* and entirely unwired (no API, no validation, no renderer). Nepali wards are numbered, not named. It is a false friend.

- [ ] **Step 4: Implement `NepalAddressDriver`**

Emits the five specs above. `province_id` options come from `Province::where('is_active', true)`; `district_id` and `local_level_id` declare `dependsOn` and are populated at render time from the parent's value. Labels are localised (`name_en` / `name_ne` per `app()->getLocale()`). Rules are `exists:provinces,id` etc.

- [ ] **Step 5: Run tests, verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Address/`
Expected: PASS (Task 1 + Task 2, 8 tests).

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/global-address-capture" ] || { echo ABORT; exit 1; }
git add app/Support/Address/Drivers/NepalAddressDriver.php database/migrations/tenant/2026_07_13_100001_add_ward_count_to_local_levels.php tests/Unit/Address/NepalAddressDriverTest.php
git commit -m "feat(address): Nepal driver with numbered ward tier"
```

---

### Task 3: The `addresses` table, model and formatter

**Files:**
- Create: `database/migrations/tenant/2026_07_13_100002_create_addresses_table.php`, `app/Models/Address.php`, `app/Models/Concerns/HasAddresses.php`, `app/Support/Address/AddressFormatter.php`
- Modify: `app/Models/Member.php`, `app/Models/MembershipRequest.php`, `app/Models/User.php` (add the `HasAddresses` trait — that is the ONLY change to these files)
- Test: `tests/Unit/Address/AddressFormatterTest.php`

**Interfaces:**
- Produces: `Address` with `kind` (`permanent`|`temporary`), `country_code`, the Nepal FK columns, the intl string columns, `formatted`. `HasAddresses::permanentAddress()` / `->temporaryAddress()` return `?Address`. `AddressFormatter::format(Address): string`.

- [ ] **Step 1: Write the failing test**

```php
public function test_it_formats_a_nepal_address_from_the_inside_out(): void
{
    $address = $this->makeNepalAddress(province: 'Lumbini', district: 'Rolpa',
                                       localLevel: 'Rolpa Municipality', ward: 7);

    $this->assertSame(
        'Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal',
        app(AddressFormatter::class)->format($address)
    );
}

public function test_it_formats_an_intl_address_using_the_country_postal_format(): void
{
    $address = Address::factory()->make([
        'country_code' => 'AE',
        'administrative_area' => 'Dubai',
        'locality' => 'Al Barsha',
        'address_line1' => 'Street 12, Building 4',
    ]);

    $this->assertSame(
        'Street 12, Building 4, Al Barsha, Dubai, United Arab Emirates',
        app(AddressFormatter::class)->format($address)
    );
}
```

- [ ] **Step 2: Run it, verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Address/AddressFormatterTest.php`
Expected: FAIL — `Class "App\Models\Address" not found`.

- [ ] **Step 3: Migration**

Exactly the schema in spec §3. Note: `enum('kind', ['permanent','temporary'])` — document the enum values in a comment per the repo's migration conventions. Index `['country_code','district_id']`. Unique on `['addressable_type','addressable_id','kind']`. Reversible `down()`.

- [ ] **Step 4: Model, trait, formatter**

`Address` model with the polymorphic `addressable()`. `HasAddresses` provides `addresses()` (morphMany) plus `permanentAddress()` / `temporaryAddress()` — implemented as **MorphOne relations, not accessors**, so `$member->permanentAddress` is `?Address` *and* `with('permanentAddress')` eager-loads (an accessor would silently N+1 a members table).

`AddressFormatter` branches on `country_code === 'NP'` (walk the FKs, localised) vs intl.

> **CORRECTED 2026-07-13 (Task 3 implementer).** The intl branch must NOT simply
> "join the libaddressinput postal format lines". The UAE's format contains **no
> `%locality`**, so joining format lines DROPS a stored `locality` — the library's
> own `DefaultFormatter` was run and does exactly that, returning
> `"Street 12, Building 4, Dubai, United Arab Emirates"` and losing "Al Barsha".
> The expected string in Step 1 is therefore unreachable that way. Instead: order
> by the country's format string, then re-insert any **stored-but-undeclared**
> field at its canonical outermost-in slot, so no stored data is ever lost from
> the line the ID card prints. Also resolve subdivision CODES to names — the
> select stores `DU`, and a card must never print `DU`. See spec §13.4/§13.6.

- [ ] **Step 5: Run tests, verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Address/`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/global-address-capture" ] || { echo ABORT; exit 1; }
git add database/migrations/tenant/2026_07_13_100002_create_addresses_table.php app/Models/Address.php app/Models/Concerns/HasAddresses.php app/Support/Address/AddressFormatter.php app/Models/Member.php app/Models/MembershipRequest.php app/Models/User.php tests/Unit/Address/AddressFormatterTest.php
git commit -m "feat(address): addresses table, model and formatter"
```

---

### Task 4: `AddressService` — save, derive, dual-write

**This is the task that prevents two production regressions. Read spec §5 and §6 before starting.**

**Files:**
- Create: `app/Services/Address/AddressService.php`
- Test: `tests/Feature/Address/AddressServiceTest.php`

**Interfaces:**
- Produces: `AddressService::save(Model $subject, string $kind, array $values): Address`.

- [ ] **Step 1: Write the failing tests — both regressions**

```php
/** REGRESSION GUARD: Rolpali's ID card resolves custom:<code> and requires is_scalar().
 *  A structured address would resolve to NULL and the card would print BLANK. */
public function test_it_dual_writes_the_flattened_string_into_the_legacy_text_field(): void
{
    $request = MembershipRequest::factory()->create();

    app(AddressService::class)->save($request, 'permanent', [
        'country_code' => 'NP', 'province_id' => $this->lumbini->id,
        'district_id' => $this->rolpa->id, 'local_level_id' => $this->rolpaMun->id, 'ward' => 7,
    ]);

    $this->assertSame(
        'Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal',
        $request->fresh()->custom_field_values['permanent_address'] ?? null,
        'The ID card reads this scalar. If it is null, Rolpali cards print blank.'
    );
}

/** REGRESSION GUARD: the district choropleth reads members.province_id/district_id/local_level_id. */
public function test_a_nepal_permanent_address_derives_the_member_location_fk_triple(): void
{
    $member = Member::factory()->create(['province_id' => null]);

    app(AddressService::class)->save($member, 'permanent', [
        'country_code' => 'NP', 'province_id' => $this->lumbini->id,
        'district_id' => $this->rolpa->id, 'local_level_id' => $this->rolpaMun->id, 'ward' => 7,
    ]);

    $member->refresh();
    $this->assertSame($this->rolpa->id, $member->district_id, 'Choropleth would lose this member.');
}

public function test_a_foreign_permanent_address_nulls_the_triple_so_the_nepal_map_stays_honest(): void
{
    $member = Member::factory()->create(['district_id' => $this->rolpa->id]);

    app(AddressService::class)->save($member, 'permanent', [
        'country_code' => 'AE', 'administrative_area' => 'Dubai', 'locality' => 'Al Barsha',
    ]);

    $this->assertNull($member->fresh()->district_id);
}

public function test_a_temporary_address_never_touches_the_fk_triple(): void
{
    $member = Member::factory()->create(['district_id' => $this->rolpa->id]);

    app(AddressService::class)->save($member, 'temporary', ['country_code' => 'QA', 'locality' => 'Doha']);

    $this->assertSame($this->rolpa->id, $member->fresh()->district_id,
        'Only the PERMANENT address drives the map. A member living in Doha is still from Rolpa.');
}
```

- [ ] **Step 2: Run them, verify they fail**

Run: `vendor/bin/phpunit tests/Feature/Address/AddressServiceTest.php`
Expected: FAIL — `AddressService` not found.

- [ ] **Step 3: Implement**

`save()` in one transaction: upsert the `Address` on `(subject, kind)`; compute `formatted` via `AddressFormatter`; **dual-write** `formatted` into the legacy text custom field; if `kind === 'permanent'`, sync-or-null the subject's `province_id/district_id/local_level_id`.

**Before writing the dual-write, read Rolpali's ID-card template `options_json.fields` slot map and confirm the legacy field codes.** The SVG placeholder is named `temporary_address` but the registration field is `current_address` — they may not match. Write to the codes the slot map actually names. **Report what you found; do not guess.**

- [ ] **Step 4: Run tests, verify they pass**

Run: `vendor/bin/phpunit tests/Feature/Address/AddressServiceTest.php`
Expected: PASS (4 tests).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/global-address-capture" ] || { echo ABORT; exit 1; }
git add app/Services/Address/AddressService.php tests/Feature/Address/AddressServiceTest.php
git commit -m "feat(address): AddressService with ID-card dual-write and map derivation"
```

---

### Task 5: Configuration — the tenant + membership-type gate

**Files:**
- Create: `app/Support/Address/AddressConfig.php`
- Modify: `config/settings.php`, `app/Livewire/Admin/Settings/MembershipSettings.php` + its Blade view
- Test: `tests/Feature/Address/AddressConfigTest.php`

**Interfaces:**
- Produces: `AddressConfig::enabled(): bool`, `::kindsFor(int $membershipTypeId): array` (subset of `['permanent','temporary']`), `::isRequired(string $kind): bool`, `::defaultCountry(string $kind): ?string`.

- [ ] **Step 1: Write the failing test — the isolation proof**

```php
public function test_it_is_disabled_by_default_so_other_tenants_are_untouched(): void
{
    $this->assertFalse(app(AddressConfig::class)->enabled(),
        'Absent config MUST mean byte-identical current behaviour for all 28 tenants.');
}

public function test_permanent_address_is_collected_on_new_registration_but_not_on_renewal(): void
{
    // THE requirement carried over from the superseded feature/rolpali-permanent-address
    // effort: you do not re-ask a renewing member for their permanent address.
    // That branch's two test files (PermanentAddressWizardTest,
    // EnsureRegistrationFieldCommandTest) were deleted in Task 3 — they drove a
    // plain-text approach and an artisan command (`registration:ensure-field`)
    // that was never written and never will be, so they could never pass. This
    // test is now the sole carrier of that requirement. Git history has them.
    $this->enableAddressCapture(permanentTypes: [$this->newRegistration->id]);

    $this->assertContains('permanent', app(AddressConfig::class)->kindsFor($this->newRegistration->id));
    $this->assertNotContains('permanent', app(AddressConfig::class)->kindsFor($this->renewal->id));
}
```

- [ ] **Step 2: Run it, verify it fails**

Run: `vendor/bin/phpunit tests/Feature/Address/AddressConfigTest.php`
Expected: FAIL — `AddressConfig` not found.

- [ ] **Step 3: Add settings defaults**

```php
// config/settings.php, under 'membership'
'address' => [
    'enabled'   => false,   // master gate. Absent => today's behaviour, exactly.
    'permanent' => ['enabled' => true, 'required' => true,  'default_country' => 'NP',   'membership_type_ids' => []],
    'temporary' => ['enabled' => true, 'required' => false, 'default_country' => null,   'membership_type_ids' => []],
],
```
`membership_type_ids: []` means **all types**. Read via `Settings::get()`; values live as rows in the tenant's own `app_settings` table, which is why isolation is structural rather than code-gated.

**Write settings with `AppSetting::updateValue()` + `Settings::flushCache()`. There is no `Settings::set()`.**

- [ ] **Step 4: `AddressConfig` + the admin UI section**

Add an "Addresses" section to `MembershipSettings`: master toggle, per-kind enable/require/default-country, and a membership-type multi-select. Use the tenant admin design tokens. When the master toggle is switched on, **also set `membership.require_location` to false** and tell the admin why — otherwise members are asked for their Nepal province/district/local level twice (spec §6).

- [ ] **Step 5: Run tests, verify they pass**

Run: `vendor/bin/phpunit tests/Feature/Address/AddressConfigTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/global-address-capture" ] || { echo ABORT; exit 1; }
git add config/settings.php app/Support/Address/AddressConfig.php app/Livewire/Admin/Settings/MembershipSettings.php resources/views/livewire/admin/settings/membership-settings.blade.php tests/Feature/Address/AddressConfigTest.php
git commit -m "feat(address): per-tenant, per-membership-type configuration gate"
```

---

### Task 6: The Livewire trait + Blade picker

**Files:**
- Create: `app/Livewire/Concerns/WithAddressCapture.php`, `resources/views/components/address/picker.blade.php`
- Test: `tests/Feature/Address/AddressPickerTest.php`

**Interfaces:**
- Produces: trait property `public array $addresses = ['permanent' => [...], 'temporary' => [...]]`; `updatedAddresses($value, $key)` resets descendants when a parent changes; `addressRules(): array`; `saveAddresses(Model $subject): void`.

- [ ] **Step 1: Write the failing test**

```php
public function test_changing_the_country_reshapes_the_form_and_clears_stale_answers(): void
{
    Livewire::test(AddressPickerHarness::class)
        ->set('addresses.permanent.country_code', 'NP')
        ->set('addresses.permanent.province_id', $this->lumbini->id)
        ->set('addresses.permanent.country_code', 'AE')   // switch country
        ->assertSet('addresses.permanent.province_id', null, 'Nepal ids must not survive a country switch.')
        ->assertSee('Emirate')
        ->assertDontSee('Province');
}

public function test_changing_the_province_clears_district_and_local_level(): void
{
    Livewire::test(AddressPickerHarness::class)
        ->set('addresses.permanent.country_code', 'NP')
        ->set('addresses.permanent.province_id', $this->lumbini->id)
        ->set('addresses.permanent.district_id', $this->rolpa->id)
        ->set('addresses.permanent.province_id', $this->bagmati->id)
        ->assertSet('addresses.permanent.district_id', null);
}
```

- [ ] **Step 2: Run it, verify it fails**

Run: `vendor/bin/phpunit tests/Feature/Address/AddressPickerTest.php`
Expected: FAIL — trait not found.

- [ ] **Step 3: Implement**

Mirror the proven `app/Livewire/Admin/Professionals/Concerns/WithLocationCascade.php` pattern (per-tier `$search`, reset-on-parent-change hooks, an FK-integrity guard). The Blade partial iterates `$schema->fields()` and renders `select` / `text` / `number` — **it must contain no country-specific logic whatsoever.** `wire:model.live` on every tier. No Alpine.

- [ ] **Step 4: Run tests, verify they pass**

Run: `vendor/bin/phpunit tests/Feature/Address/AddressPickerTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/global-address-capture" ] || { echo ABORT; exit 1; }
git add app/Livewire/Concerns/WithAddressCapture.php resources/views/components/address/picker.blade.php tests/Feature/Address/AddressPickerTest.php
git commit -m "feat(address): schema-driven Livewire address picker"
```

---

### Task 7: Wire the four hosts

**Files:**
- Modify: `app/Livewire/Public/RegistrationWizard.php` (+ view), `app/Livewire/Admin/Membership/MemberCreate.php`, `app/Livewire/Admin/Membership/MemberForm.php`, `app/Livewire/User/ProfileCompletion.php` (+ views)
- Test: `tests/Feature/Address/RegistrationWizardAddressTest.php`

- [ ] **Step 1: Write the failing end-to-end test**

```php
public function test_a_member_registers_with_a_nepal_permanent_and_a_qatar_temporary_address(): void
{
    $this->enableAddressCapture();

    Livewire::test(RegistrationWizard::class)
        ->set('membershipTypeId', $this->newRegistration->id)->call('selectType')
        ->set('name', 'Ram Bahadur')->set('email', 'ram@example.com')
        ->set('phone', '9800000001')->set('password', 'secret123')
        ->call('saveAccount')
        ->set('addresses.permanent.country_code', 'NP')
        ->set('addresses.permanent.province_id', $this->lumbini->id)
        ->set('addresses.permanent.district_id', $this->rolpa->id)
        ->set('addresses.permanent.local_level_id', $this->rolpaMun->id)
        ->set('addresses.permanent.ward', 7)
        ->set('addresses.temporary.country_code', 'QA')
        ->set('addresses.temporary.locality', 'Doha')
        ->call('saveFields')
        ->set('acceptTerms', true)->call('submit')
        ->assertHasNoErrors();

    $request = MembershipRequest::query()->firstOrFail();
    $this->assertSame('NP', $request->permanentAddress->country_code);
    $this->assertSame('QA', $request->temporaryAddress->country_code);
    $this->assertSame($this->rolpa->id, $request->district_id, 'FK triple derived from the permanent address.');
}

public function test_a_blank_required_permanent_address_blocks_the_submit_entirely(): void
{
    $this->enableAddressCapture();
    // ... drive the wizard leaving addresses.permanent blank ...
    $this->assertSame(0, MembershipRequest::query()->count());
}
```

- [ ] **Step 2: Run it, verify it fails.** Expected: FAIL — the wizard renders no address fields.

- [ ] **Step 3: Implement.** Each host `use`s `WithAddressCapture`, renders `<x-address.picker kind="permanent" />` for each kind returned by `AddressConfig::kindsFor($membershipTypeId)`, merges `addressRules()` into its validation, and calls `saveAddresses($subject)` on persist. **Existing registration fields keep rendering exactly as they do today — the address block is additive, rendered alongside them, not instead of them.**

- [ ] **Step 4: Run tests, verify they pass.**

- [ ] **Step 5: Commit** (explicit paths).

---

### Task 8: ID card + CSV export

**Files:**
- Modify: `app/Livewire/Admin/Membership/MemberTable.php` (`export()`)
- Test: `tests/Feature/Address/IdCardAddressRegressionTest.php`, `tests/Feature/Address/MemberExportAddressTest.php`

- [ ] **Step 1: Write the failing regression test — this is the one that protects production**

```php
public function test_rolpalis_id_card_still_prints_both_addresses_when_they_are_structured(): void
{
    $member = $this->memberWithStructuredAddresses();       // NP permanent, AE temporary
    $svg = app(IdCardRenderer::class)->render($member, 'institutional-portrait-v2');

    $this->assertStringContainsString('Rolpa Municipality', $svg);
    $this->assertStringNotContainsString('{{permanent_address}}', $svg, 'Unsubstituted placeholder = blank card.');
}
```

- [ ] **Step 2: Run it, verify it fails or passes.** If Task 4's dual-write is correct this may pass immediately — **that is fine and expected**. The test exists to *lock the behaviour in*, not to force new code. If it fails, the dual-write is writing to the wrong legacy field code — fix Task 4, do not weaken the test.

- [ ] **Step 3: Add the CSV columns.** Permanent Address (formatted), Permanent Country, Permanent District, Temporary Address, Temporary Country — **only when `AddressConfig::enabled()`**, so a tenant without the feature gets a byte-identical CSV.

- [ ] **Step 4: Run tests, verify they pass.**

- [ ] **Step 5: Commit** (explicit paths).

---

### Task 9: Rolpali backfill + the isolation proof

**Files:**
- Create: `app/Console/Commands/BackfillAddressesCommand.php`
- Test: `tests/Feature/Address/TenantIsolationTest.php`, `tests/Feature/Address/BackfillAddressesTest.php`

- [ ] **Step 1: Write the failing isolation test — the merge gate**

```php
/** The single most important test in this plan. If it fails, we broke 27 other tenants. */
public function test_a_tenant_without_the_setting_sees_no_change_whatsoever(): void
{
    $this->createTestTenant('ncda');       // never enables address capture

    Livewire::test(RegistrationWizard::class)
        ->set('membershipTypeId', $this->newRegistration->id)->call('selectType')
        ->assertDontSee('Permanent Address')
        ->assertDontSee('Country');

    $this->assertFalse(Schema::hasColumn('members', 'country_code'),
        'No column was added to members. The FK triple is the only member-level location.');
}
```

- [ ] **Step 2: Run it, verify it passes** (it should — the gate is off by default). If it *fails*, the feature is leaking into other tenants. **Stop and report — do not proceed.**

- [ ] **Step 3: Write the backfill command**

Idempotent, `--tenant=` option, `--dry-run` first. Creates `addresses` rows with `country_code='NP'`, `address_line1 = <the old free text>`, `formatted = <the old free text>`, everything else NULL.

**Do NOT parse the Nepali free text into district ids.** It is unreliable and would silently mis-assign real members onto the choropleth. Unstructured is honest; wrong is not.

- [ ] **Step 4: Run the whole suite.**

Run: `vendor/bin/phpunit` (isolated test DB)
Expected: PASS, no regressions in the existing suite.

- [ ] **Step 5: Commit** (explicit paths).

---

## Definition of done for Phase 1

- [ ] Full suite green in the worktree's own `vendor/`, against an isolated test DB.
- [ ] `vendor/bin/pint` clean on all touched files.
- [ ] `git diff main --stat` touches **none** of the files listed under Global Constraints "Do not touch".
- [ ] `git diff main -- routes/ app/Http/Controllers/Api/` is **empty** — Phase 1 makes no API change.
- [ ] Adversarial review agent passes on the diff.
- [ ] PR opened. **Do not merge, do not deploy** — the owner holds that gate.
