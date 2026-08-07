# API Tester — Multi-Tenant Picker, Self-Service Credentials, Swagger-Style Docs, Layout Polish

**Date:** 2026-05-12
**Status:** Draft for review
**Scope:** Superadmin → System → API Tester. One PR. No DB schema changes outside one column add.
**Predecessor specs:**
- `2026-05-08-superadmin-api-tester-design.md` (introduced the API tester, `test.fewaoms.com` as fixed target, central-DB credentials)

## Problem

The API tester today is wired to a single hard-coded target tenant (`test.fewaoms.com` via `config('platform.api_tester.target_tenant_domain')`). Four pain points have surfaced in daily use:

1. **No way to test another tenant.** Operators routinely need to hit `xyz.fewaoms.com`, `namf.fewaoms.com`, etc., to reproduce tenant-specific bugs. Today they have to override `.env` and reboot the container.
2. **Empty-state forces SSH.** When a tenant has no tester credentials, the UI tells the operator to run two artisan commands (`db:seed --class=ApiTesterTestTenantSeeder` and `apis:rotate-test-credentials`). This is the only major action in the tester that still requires terminal access.
3. **Docs tab looks like a settings page.** The current "Description" / "Path parameters" / "Request body" layout is functional but doesn't read like an API doc. Operators jump to Postman because it feels closer to real documentation.
4. **Cramped endpoint list + chunky scrollbar.** The `w-72` (288px) left aside truncates most URIs (e.g., `api/v1/business-directory/listings/{id}/contact-attempts`) and the default browser scrollbar eats horizontal space.

## Goals

- Pick any active tenant from a dropdown. Selection persists per superadmin across sessions.
- Seed and rotate tester credentials for any tenant from the UI — no terminal.
- Docs tab feels like Swagger/OpenAPI: structured cards per concern (description / params / request body / responses).
- Endpoint list 25% wider; scrollbars throughout the tester are 2px and styled.

## Non-Goals

- No change to how endpoints are discovered or synced (`apis:sync` and `ApiEndpointDescriptionsSeeder` stay as-is).
- No change to History, Fixtures, or Try-It tab UI beyond their dependence on the picked tenant.
- No new auth scopes for the picker — any superadmin with access to the tester can switch tenants.
- No multi-domain support per tenant — each tenant's primary domain is used as the target host.

---

## Design

### 1. Multi-Tenant Picker (Persisted)

#### UI placement

The existing header strip in `apis-page.blade.php` (the row that shows bearer-token pills) gains a tenant picker on the left:

```
┌──────────────────────────────────────────────────────────────────────┐
│ Tenant: [▼ xyz.fewaoms.com    ]   🔑 Bearer: [Super][Staff][Member]  │
│ (sandbox pill if is_system)                                  [Rotate]│
└──────────────────────────────────────────────────────────────────────┘
```

- The picker is a small select rendered next to the existing `<code>` that shows the target domain. The `<code>` is removed; its info is now inside the picker option label.
- Option label format: `<tenant.name> — <primary_domain>`, plus a `· sandbox` suffix in muted text when `is_system = true`.
- Active tenant's domain shows as the picker's selected text.

#### Persistence

- New migration adds `superadmin_users.preferred_api_tester_tenant_id` (`unsignedBigInteger`, nullable, FK → `tenants.id`, `onDelete('set null')`).
- On render, the resolver (see below) reads this column. Picker change calls `setTenant(int $tenantId)` on `ApisPage`, which writes the column and re-renders.
- On first-ever render with no preference, the resolver picks the tenant whose primary domain matches `config('platform.api_tester.target_tenant_domain')` and writes that to the column. If the config-matched tenant doesn't exist, picks the first active `is_system = true` tenant; if none, picks the first active tenant.

#### `TargetTenantResolver` service

New file: `app/Services/Superadmin/ApiTester/TargetTenantResolver.php`

```php
final class TargetTenantResolver
{
    public function current(?SuperadminUser $actor = null): Tenant
    {
        $actor ??= auth('superadmin')->user();

        if ($actor?->preferred_api_tester_tenant_id) {
            $tenant = Tenant::find($actor->preferred_api_tester_tenant_id);
            if ($tenant) {
                return $tenant;
            }
        }

        return $this->fallback();
    }

    public function currentDomain(?SuperadminUser $actor = null): string
    {
        return $this->primaryDomainFor($this->current($actor));
    }

    public function listAvailable(): Collection
    {
        return Tenant::where('status', 'active')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->with(['domains' => fn ($q) => $q->orderBy('id')->limit(1)])
            ->get();
    }

    public function setForActor(SuperadminUser $actor, Tenant $tenant): void
    {
        $actor->update(['preferred_api_tester_tenant_id' => $tenant->id]);
    }

    private function fallback(): Tenant { /* config-match → is_system → first active */ }
    private function primaryDomainFor(Tenant $tenant): string { /* first domain */ }
}
```

The resolver is the single point of truth. Every consumer of `config('platform.api_tester.target_tenant_domain')` in the tester namespace is rewritten to call `$resolver->currentDomain()`.

#### Callers to migrate

| File | Current call | New call |
|---|---|---|
| `ApisPage::bearerTokens()` | `config('platform...')` | `$this->resolver->currentDomain()` |
| `ApisPage::render()` (passes `targetDomain` to view) | same | same |
| `ApiTestRunner::run()` (`$domain` variable) | `config(...)` arg from caller | accept `Tenant` arg from caller |
| `TryItTab::autoSelectRunAs()` | `config(...)` | resolver |
| `TryItTab::curl()` | `config(...)` | resolver |
| `TokensTab::render()` + `rotate()` | `config(...)` | resolver |

`ApiTestRunner::run()` signature gains a `string $targetDomain` parameter (string, not `Tenant` — the runner only needs the host). Callers pass `$resolver->currentDomain()`. The runner's internal `resolveTokenFor` is updated to take `$targetDomain` as an argument instead of reading config.

The fallback `config('platform.api_tester.target_tenant_domain', 'test.fewaoms.com')` stays as a last resort inside `TargetTenantResolver::fallback()` only — no other code path reads the config directly.

#### Safety prompt for non-sandbox tenants

When the operator picks a tenant where `is_system = false`, a confirm dialog fires *before* the picker commits:

> *"Switch API Tester to **{Tenant Name}** ({domain})? This is a real tenant — Try-It runs will hit its live database. Seed and rotate operations will create tester users in its DB."*

Confirmation is via native `confirm()` from a small Alpine handler on the picker. Cancelling leaves the previous selection intact.

### 2. Self-Service Seed + Rotate

#### `TesterCredentialSeeder` service

New file: `app/Services/Superadmin/ApiTester/TesterCredentialSeeder.php`

The existing seeder logic in `database/seeders/ApiTesterTestTenantSeeder.php` is extracted into this service so it can be invoked from Livewire as well as artisan. The seeder retains its current artisan signature (for backward compat with deploy scripts) but becomes a thin shell:

```php
class ApiTesterTestTenantSeeder extends Seeder
{
    public function run(): void
    {
        $domain = config('platform.api_tester.target_tenant_domain', 'test.fewaoms.com');
        $tenant = $this->ensureTenant($domain); // create if missing, set is_system
        app(TesterCredentialSeeder::class)->seedFor($tenant);
    }
}
```

The service:

```php
final class TesterCredentialSeeder
{
    /** Returns the count of credentials seeded or refreshed. */
    public function seedFor(Tenant $tenant): int
    {
        tenancy()->initialize($tenant);
        try {
            $count = 0;
            foreach (self::USERS as $u) {
                $this->ensureTesterUser($tenant, $u);
                $count++;
            }
            return $count;
        } finally {
            tenancy()->end();
        }
    }

    private function ensureTesterUser(Tenant $tenant, array $u): void
    {
        // Email is deterministic per-tenant so it's safe to seed real tenants
        // without colliding with real users:
        $email = sprintf('tester-%s@%s.test', strtolower($u['role']), $tenant->slug);

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'API Tester — '.$u['label'],
                'password' => bcrypt(Str::random(32)),
                'is_admin' => $u['role'] === 'admin',
                'is_member' => $u['role'] === 'member',
                'is_active' => true,
            ]
        );

        $user->tokens()->delete(); // start from a clean slate on every seed
        $token = $user->createToken('api-tester-'.strtolower($u['label']))->plainTextToken;

        TenantTestCredential::updateOrCreate(
            ['tenant_id' => $tenant->id, 'label' => $u['label']],
            [
                'username' => $email,
                'token_encrypted' => $token,
                'last_rotated_at' => now(),
                'is_default' => $u['label'] === 'Staff',
            ]
        );
    }
}
```

Key change vs the existing seeder: the email is **per-tenant** (`tester-staff@<slug>.test`), not global (`tester-staff@fewaoms.com`). This is a strict prerequisite for seeding multiple tenants — otherwise a `User::firstOrCreate` in tenant A picks up the row from tenant B (different DBs, but the constant emails would still confuse operators).

The existing `test.fewaoms.com` rows in production retain their old emails (`tester-*@fewaoms.com`) because they're already seeded. The new email format only applies to *new* tenants seeded via the UI.

#### Livewire actions

**`TokensTab`** gains:

```php
public function seed(TesterCredentialSeeder $seeder, TargetTenantResolver $resolver): void
{
    $tenant = $resolver->current();
    $seeder->seedFor($tenant);

    // After seeding, immediately mint fresh tokens (the seeder already does
    // this, but call rotate to keep the audit trail consistent):
    Artisan::call('apis:rotate-test-credentials', [
        '--tenant' => $resolver->currentDomain(),
    ]);

    $this->dispatch('toast', type: 'success', message: '3 tester users seeded.');
}
```

`TokensTab::rotate()` is updated to use the resolver's domain instead of the config.

**`ApisPage`** gains:

```php
public function setTenant(int $tenantId): void
{
    $tenant = Tenant::findOrFail($tenantId);
    app(TargetTenantResolver::class)->setForActor(auth('superadmin')->user(), $tenant);
    // Re-render — child Livewire components pick up the new domain via the resolver.
}

public function rotateFromHeader(): void
{
    Artisan::call('apis:rotate-test-credentials', [
        '--tenant' => app(TargetTenantResolver::class)->currentDomain(),
    ]);
    $this->dispatch('toast', type: 'success', message: 'Tokens rotated.');
}
```

#### Empty-state rewrite

`apis-page.blade.php` header empty state changes from:

> *No tester credentials yet. Run `php artisan db:seed --class=ApiTesterTestTenantSeeder` then `php artisan apis:rotate-test-credentials`.*

to:

> *No credentials for **{Tenant Name}**.* `[ Seed tester users ]`

The button wires to `wire:click="setTab('tokens')"` so the operator lands on the Tokens tab where the prominent seed flow lives.

In `tokens-tab.blade.php`, both empty states (tenant-missing and credentials-missing) collapse into one: an info card explaining what seeding does, plus a single primary button **"Seed tester users for {tenant}"** that triggers `wire:click="seed"`. The pre-existing artisan-command instructions are deleted.

#### Header rotate icon

The header strip's "All tokens" button stays. A new icon-button is added next to it:

```
[ All tokens ] [ ⟳ ]   ← Rotate (calls $this->rotateFromHeader)
```

The icon-button has a `confirm()` dialog identical to the existing one on the Tokens tab.

### 3. Swagger-Style Docs Tab

#### Structure

`docs-tab.blade.php` is rewritten as a single column of distinct cards. No two-column split (the screen is already split — left = endpoint tree, right = workspace).

```
┌── Endpoint header (full width, not a card) ───────────────────────┐
│  POST  /api/v1/business-directory/listings        🔒 auth         │
│  Tags: business-directory · directory                              │
└───────────────────────────────────────────────────────────────────┘

┌── Description ──────────────────────────────────────  [✎ edit]──┐
│  (Markdown prose — prose-invert, prose-sm)                       │
└──────────────────────────────────────────────────────────────────┘

┌── Parameters ───────────────────────────────────────────────────┐
│  ► Path                                                          │
│      • id   (uuid, required)                                     │
│  ► Query                                                         │
│      • lang   (string, optional)   "en | ne"                     │
│  ► Headers                                                       │
│      • Accept-Language  (auto-injected)                          │
└──────────────────────────────────────────────────────────────────┘

┌── Request Body ─────────────────────────────────────────────────┐
│  title_en              string · required                         │
│      max:120                                                     │
│  title_ne              string · required                         │
│      max:120                                                     │
│  contacts              array<object>                             │
│    └─ contacts[].phone string · required                         │
│       regex:/^9[78]…/                                            │
│  documents             array<object> · optional                  │
│    └─ documents[].id   integer                                   │
└──────────────────────────────────────────────────────────────────┘

┌── Responses ────────────────────────────────────────────────────┐
│  ▼ 200 OK          ✓ Success                                     │
│     (pretty-printed fixture body)                  [copy]        │
│  ▶ 401 Unauthorized                                              │
│  ▶ 422 Validation                                                │
│  ▶ 500 Internal                                                  │
└──────────────────────────────────────────────────────────────────┘

┌── Try it ───────────────────────────────────────────────────────┐
│  [ Open Try It tab → ]                                           │
└──────────────────────────────────────────────────────────────────┘
```

#### Card mechanics

- All cards use `<details>` for native expand/collapse. Default open for Description, Parameters, Request Body. Default open for the 2xx response only; non-2xx responses are collapsed.
- Card visual tokens: `border border-gray-800 rounded-lg bg-gray-950/50`, header `px-4 py-2.5` with `text-sm font-semibold text-gray-100`, body `px-4 py-3`.
- Status-code pills reuse the existing color scheme: 2xx emerald, 3xx blue, 4xx amber, 5xx rose.
- Required pill: `bg-rose-500/15 text-rose-300 text-[10px]` with an asterisk icon.

#### Request body schema tree

`request_rules` is a flat dot-notated array (`'documents.*.code' => ['required','string']`). The blade rewrites this to a nested tree via a small helper in `DocsTab`:

```php
private function buildSchemaTree(array $rules): array
{
    $tree = [];
    foreach ($rules as $field => $ruleList) {
        $segments = explode('.', $field);
        $cursor = &$tree;
        foreach ($segments as $i => $seg) {
            if (! isset($cursor[$seg])) {
                $cursor[$seg] = ['_rules' => null, '_children' => []];
            }
            if ($i === count($segments) - 1) {
                $cursor[$seg]['_rules'] = $this->normalizeRules($ruleList);
            }
            $cursor = &$cursor[$seg]['_children'];
        }
    }
    return $tree;
}
```

The blade renders this recursively with indentation per level. Validation rules are shown as small chips below each leaf field (`max:120`, `regex:…`, `in:a,b,c`, etc.). The `*` segment is rendered as `[]` (array indicator) inline with the parent field name (e.g., `documents[].code`).

#### Markdown prose tightening

Current: `prose prose-invert prose-sm`. New (in the same Tailwind classlist):
- `max-w-3xl` (was `max-w-none` — wrap long lines)
- `prose-headings:text-gray-100 prose-headings:font-semibold`
- `prose-p:text-gray-300 prose-p:leading-relaxed`
- `prose-code:bg-gray-900 prose-code:text-gray-200 prose-code:rounded prose-code:px-1 prose-code:py-0.5 prose-code:font-mono prose-code:text-xs`
- `prose-code:before:hidden prose-code:after:hidden` (kills the default backtick rendering)
- `prose-pre:bg-gray-950 prose-pre:border prose-pre:border-gray-800`
- `prose-a:text-indigo-400`

### 4. Wider List + Thin Scrollbars

#### Width change

`apis-page.blade.php:62`:

```diff
- <aside class="w-72 flex-shrink-0 border-r border-gray-800 bg-gray-950">
+ <aside class="w-90 flex-shrink-0 border-r border-gray-800 bg-gray-950">
```

`w-90` is 360px — exactly 25% wider than `w-72` (288px). Tailwind doesn't ship `w-90` by default, so either:
- Add it to `tailwind.config.js` under `theme.extend.spacing` (preferred), or
- Use the arbitrary value `w-[360px]` directly (acceptable but less consistent).

The spec assumes the config-extend route.

#### Thin scrollbar utility

New utility in `resources/css/app.css`:

```css
.scrollbar-thin {
    scrollbar-width: thin;
    scrollbar-color: rgb(75 85 99) transparent; /* thumb track */
}

.scrollbar-thin::-webkit-scrollbar {
    width: 2px;
    height: 2px;
}

.scrollbar-thin::-webkit-scrollbar-track {
    background: transparent;
}

.scrollbar-thin::-webkit-scrollbar-thumb {
    background-color: rgb(75 85 99); /* gray-600 */
    border-radius: 9999px;
}

.scrollbar-thin::-webkit-scrollbar-thumb:hover {
    background-color: rgb(107 114 128); /* gray-500 */
}
```

#### Apply to scroll panes

- `endpoint-tree.blade.php:14` — list scroller
- `endpoint-workspace.blade.php:65` — workspace content scroller
- `apis-page.blade.php:76` — standalone tokens scroller
- The `<pre class="max-h-[32rem] overflow-auto …">` in `try-it-tab.blade.php` and the same pattern in `docs-tab.blade.php` for response bodies

Each gets the `scrollbar-thin` class appended.

The outer page container in `apis-page.blade.php:1` keeps `overflow-hidden` (no scrollbar on the outer shell).

---

## Data Model

### Migration: `add_preferred_api_tester_tenant_id_to_superadmin_users`

```php
Schema::table('superadmin_users', function (Blueprint $table) {
    $table->unsignedBigInteger('preferred_api_tester_tenant_id')->nullable()->after('id');
    $table->foreign('preferred_api_tester_tenant_id')
        ->references('id')->on('tenants')
        ->nullOnDelete();
});
```

The column lives on the **central** DB (where `superadmin_users` already lives — confirmed by `MEMORY.md → AdminUser vs SuperadminUser`). FK targets `tenants.id` on the same connection.

### No new tables

- `tenant_test_credentials` already supports multiple tenants (it has `tenant_id`).
- No changes to `api_endpoints`, `api_endpoint_fixtures`, `api_endpoint_runs`.

---

## Error Handling

| Scenario | Behavior |
|---|---|
| Picked tenant deleted between page load and action | FK `onDelete('set null')` clears the preference. Resolver falls back to the config tenant. The next render shows the fallback tenant. |
| No tenants exist at all (e.g., fresh install) | Resolver throws `RuntimeException("No tenants available")`. The header shows a fallback card *"No tenants found — provision one in Tenants → Create."* No picker rendered. |
| Seed against a tenant whose tenancy DB is missing | `tenancy()->initialize()` throws. Service catches, returns a typed `SeedingFailed` exception with the tenant ID. Livewire surfaces a `toast(type: 'error', message: …)`. No half-seeded state because the loop runs inside an initialized tenancy context. |
| Rotate against a tenant with no tester users (User rows missing) | Existing command already prints `User … not found in tenant DB; skipping.` We surface this as a warning toast with the count of skipped users. |
| Invalid `request_rules` shape (e.g., a rule that's neither string nor array) | `buildSchemaTree` ignores it. Docs tab still renders the rest of the schema. No 500. |

---

## Tests

### Unit / service

- `tests/Feature/Superadmin/Apis/TargetTenantResolverTest.php`
  - Falls back to config-matched tenant when no preference set
  - Falls back to first `is_system` tenant when config tenant doesn't exist
  - Returns preference when set
  - `setForActor` persists the column
  - `listAvailable` orders `is_system` first, then alphabetically

- `tests/Feature/Superadmin/Apis/TesterCredentialSeederTest.php`
  - `seedFor(tenant)` creates 3 users in the tenant's DB
  - Idempotent: second call doesn't create duplicate user rows
  - Each call refreshes tokens (existing tokens deleted, new minted)
  - Email is per-tenant (`tester-staff@<slug>.test`)
  - `tenant_test_credentials` rows updated with new `last_rotated_at`

### Livewire

- `tests/Feature/Superadmin/Apis/ApisPageTest.php`
  - `setTenant(id)` writes `preferred_api_tester_tenant_id`
  - `bearerTokens()` returns credentials for the picked tenant
  - Header shows picked tenant's domain

- `tests/Feature/Superadmin/Apis/TokensTabTest.php` (extension of existing)
  - `seed` action invokes service for the picked tenant
  - `rotate` action uses the picked tenant's domain
  - Toast fires on both

### Runner / TryIt

- `tests/Feature/Superadmin/Apis/ApiTestRunnerTest.php` (extension)
  - Routes the request URL to the picked tenant's domain, not config default
  - `resolveTokenFor` looks up credentials by picked tenant ID

- `tests/Feature/Superadmin/Apis/TryItTabTest.php` (extension)
  - `curl` computed uses picked tenant's domain
  - `autoSelectRunAs` reads credentials of picked tenant

### Visual / regression

- Existing `ApiTesterTestTenantSeederTest` must continue to pass (the central seeder is just a thin shell now).
- Existing `RotateTestCredentialsCommandTest` must continue to pass (no signature change).

---

## Build Sequence

1. **Migration + model** — add `preferred_api_tester_tenant_id` column, add fillable + cast on `SuperadminUser`.
2. **`TargetTenantResolver` service + test.** Wire it into the container.
3. **`TesterCredentialSeeder` service + test.** Refactor `ApiTesterTestTenantSeeder` to delegate.
4. **`ApisPage` + view** — picker UI, `setTenant`, `rotateFromHeader`, empty-state rewrite, scrollbar utility, width change.
5. **`TokensTab` + view** — seed button, use resolver, consolidate empty states.
6. **`ApiTestRunner`** — accept `Tenant` arg (or domain) instead of reading config.
7. **`TryItTab` + view** — pass picked tenant to runner; use resolver in `curl`/`autoSelectRunAs`. Apply scrollbar class to long panes.
8. **`DocsTab` + view rewrite** — Swagger-style cards, schema tree builder, prose tightening, scrollbar class on response panes.
9. **`tailwind.config.js`** — add `w-90` if going the config route. Verify scrollbar utility in built CSS.
10. **End-to-end smoke** — switch tenant → seed → rotate → run a GET on each tenant → confirm Try-It hits the right host.
11. **Update `api-tester-sync` doc** in `AGENTS.md` if the seeder semantics changed enough to warrant a note (likely no).

---

## Risks

- **Real-tenant pollution.** Seeding against a non-`is_system` tenant creates 3 `User` rows in that tenant's DB. The per-tenant deterministic email format makes the rows recognizable, and the safety prompt asks before proceeding, but operators *will* eventually seed a real tenant. **Mitigation (in scope):** `TesterCredentialSeeder::seedFor` writes a `TenantSecretAudit` row with `action='tester_credentials_seeded'`, `actor_type='superadmin'`, and the seeding superadmin's id. This matches the existing rotate audit pattern and gives us a forensic trail without extra UI work.
- **FK on central DB.** `superadmin_users.preferred_api_tester_tenant_id` → `tenants.id` are both on the central connection. Confirmed. No cross-DB FK issue.
- **Picker selection vs Livewire child component lifecycle.** When `setTenant` runs on `ApisPage`, child Livewire components (`endpoint-workspace`, `tokens-tab`) need to re-render so their internal resolver call picks up the new tenant. Strategy: `ApisPage` emits a `tenant-changed` event; `TokensTab` listens with `#[On('tenant-changed')]` and refreshes. `EndpointWorkspace` doesn't need to react — its `endpoint-id` is stable and its children call the resolver on render.
- **Sanctum token TTL.** Sanctum personal access tokens don't expire by default. Rotating revokes all prior tokens for the user (`$user->tokens()->delete()`). Anyone holding a copied token in Postman has to re-copy. Already true for the existing flow; documented in the rotate confirm dialog.

---

## Out of Scope

- Customizing tester user roles per tenant (always Super/Staff/Member).
- Multiple credentials per role (e.g., Member-A, Member-B).
- API tester access for non-superadmin users.
- Editable target domain (still derived from `tenant.domains` first row).
- Showing tester user *passwords* in the UI (Sanctum tokens only — passwords are random 32-char and discarded after bcrypt).
