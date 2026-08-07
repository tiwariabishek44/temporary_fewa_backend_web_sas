# Superadmin Internal API Tester & Docs — Design Spec

**Status:** Draft (approved sections 1–5 in brainstorming, awaiting implementation plan)
**Date:** 2026-05-08
**Owner:** Platform / Superadmin
**Branch target:** `feat/superadmin-api-tester`

---

## 1. Overview

Build an internal Postman-like tool inside the superadmin panel for browsing,
documenting, and live-testing the tenant-facing REST API. Sits at
`/superadmin/system/apis` under a new "System" sidebar group. Targets a
designated test tenant (`test.fewaoms.com`) for every test run, with auto-
injected auth, persisted run history, and pinnable canonical fixtures that
double as documentation examples.

### Goals

- Single source of truth for "what tenant API endpoints exist, what they
  accept, and what they return."
- Zero-friction live testing: pick endpoint, pick role, click Send.
- Persisted history per endpoint with diff-vs-fixture support.
- Authored human description per endpoint, editable from the UI, seeded
  for every currently-shipping `tenant-api.php` route.
- Protect `test.fewaoms.com` from accidental deletion in the admin panel.

### Non-goals

- External / customer-facing API documentation (this is operator tooling).
- Central API or superadmin Livewire endpoints in phase 1.
- Automated regression suite — this is interactive tooling, not CI.
- OpenAPI export / Scribe-style annotation discipline.

---

## 2. Architecture & Data Model

All tester state lives in the **central database**. The test tenant's DB is
only touched via real HTTP loopback during a test run.

### 2.1 New tables

#### `api_endpoints` — registry of discovered routes

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `method` | string(8) | `GET`/`POST`/etc |
| `uri` | string(255) | e.g. `api/v1/members/{member}` |
| `route_name` | string nullable | Laravel route name |
| `controller_action` | string nullable | `App\Http\Controllers\Api\V1\Members\MemberController@show` |
| `middleware` | json | array of middleware names |
| `tag` | string | derived from controller namespace folder (e.g. `Members`) |
| `auth_required` | boolean | true if any auth middleware present |
| `path_params` | json | `[{"name": "member", "type": "int"}]` |
| `request_rules` | json nullable | from `FormRequest::rules()` reflection |
| `summary` | string nullable | first sentence of controller method PHPDoc |
| `description` | longtext nullable | human-edited markdown |
| `deprecated_at` | timestamp nullable | |
| `is_orphaned` | boolean default false | route no longer exists in code |
| `last_synced_at` | timestamp | set by `apis:sync` |
| `created_at`/`updated_at` | timestamps | |

Unique key on `(method, uri)`.

#### `api_endpoint_runs` — execution history (FIFO, max 50/endpoint, pinned exempt)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `api_endpoint_id` | fk | |
| `ran_by_admin_user_id` | fk nullable | superadmin user who clicked Send |
| `run_as` | enum | `superadmin\|staff\|member\|anonymous\|custom` |
| `request_method`, `request_uri` | string | snapshot at run time |
| `request_headers` | json | `Authorization` value redacted to `Bearer ****abc1` before save |
| `request_body` | longtext nullable | JSON or text |
| `dry_run` | boolean default false | |
| `response_status` | smallint | 0 if exception |
| `response_headers` | json | |
| `response_body` | longtext | |
| `response_size_bytes` | int | |
| `duration_ms` | int | |
| `error_message` | string nullable | when status = 0 |
| `pinned` | boolean default false | exempt from FIFO prune |
| `created_at` | timestamp | |

Index on `(api_endpoint_id, created_at)`.

#### `api_endpoint_fixtures` — canonical examples shown in Docs tab

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `api_endpoint_id` | fk | |
| `name` | string | e.g. `successful_create`, `validation_error` |
| `request_payload` | json nullable | |
| `response_status` | smallint | |
| `response_headers` | json | |
| `response_body` | longtext | |
| `pinned_from_run_id` | fk nullable | provenance |
| `notes` | text nullable | |
| `created_by_admin_user_id` | fk nullable | |
| `created_at`/`updated_at` | timestamps | |

Unique key on `(api_endpoint_id, name)`.

### 2.2 New column on `tenants`

- `is_system` boolean, default false. Migration backfills `true` for the row
  whose primary domain matches `test.fewaoms.com`.
- Used by `TenantTable` / `TenantDetail` Livewire components to hide the delete
  button and render a "System" badge.
- **Enforcement is UI-only** — programmatic / tinker delete is still possible
  (per explicit decision; matches the "undeletable from admin panel" wording).

### 2.3 New platform setting

- Key: `api_tester.target_tenant_domain`
- Default: `test.fewaoms.com`
- Editable in `PlatformSettingsPage` for ops who want to retarget without code
  changes (e.g., to `staging.fewaoms.com`).

---

## 3. Auth & Execution Flow

### 3.1 Test credential storage

New central table `tenant_test_credentials`:

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `tenant_id` | fk | typically the system tenant |
| `label` | string | `Superadmin`, `Staff`, `Member` |
| `username` | string | email/identifier inside tenant DB |
| `token_encrypted` | text | Laravel `encrypted` cast (Sanctum plain token) |
| `last_rotated_at` | timestamp | |
| `is_default` | boolean default false | |
| `created_at`/`updated_at` | timestamps | |

### 3.2 Initial seed

`ApiTesterTestTenantSeeder`:

1. Ensure tenant with primary domain `test.fewaoms.com` exists; create if not
   (re-uses existing `TenantProvisioner` service).
2. Set `is_system = true`.
3. Configure tenant settings (inside tenant DB):
   - `notification_channels.sms.driver = log`
   - `notification_channels.push.driver = log`
   - Payment gateways → sandbox / null
4. Inside tenant DB, create three users:
   `tester-superadmin@fewaoms.com` (admin role), `tester-staff@fewaoms.com`
   (staff role), `tester-member@fewaoms.com` (member role).
5. For each, mint a Sanctum personal access token, encrypt with central
   app key, write to `tenant_test_credentials`.

### 3.3 Token rotation

Console: `php artisan apis:rotate-test-credentials [--tenant=test.fewaoms.com]`.
UI button: "Rotate tokens now" in the API tester page header (option B from
Q3). Rotation:

1. Enter tenant context.
2. Revoke all `personal_access_tokens` for the three test users.
3. Mint new tokens.
4. Update `tenant_test_credentials.token_encrypted` + `last_rotated_at`.
5. Append entry to existing `tenant_secret_audits` for traceability.

### 3.4 Request execution

New service: `App\Services\Superadmin\ApiTester\ApiTestRunner`.

```
ApiTestRunner::run(
    ApiEndpoint $endpoint,
    array $pathParams,
    array $queryParams,
    array $headers,
    string|array|null $body,
    string $runAs,            // 'superadmin' | 'staff' | 'member' | 'anonymous' | 'custom'
    ?string $customToken,
    bool $dryRun,
    AdminUser $actor,
): ApiTestResult
```

Behavior:

1. Resolve URL: `https://{platformSetting('api_tester.target_tenant_domain')}/{uri_substituted}`
2. Resolve token from `tenant_test_credentials` (or use `customToken`, or
   none for `anonymous`).
3. Build request via Laravel `Http`:
   ```php
   Http::asJson()
       ->withHeaders(array_merge([
           'Accept' => 'application/json',
           'X-Tester-Run-Id' => $runId = (string) Str::uuid(),
           'X-Tester-Signature' => hash_hmac('sha256', $runId, config('app.key')),
       ], $headers))
       ->when($token, fn ($r) => $r->withToken($token))
       ->when($dryRun, fn ($r) => $r->withHeaders(['X-Tester-Dry-Run' => '1']))
       ->timeout(30)
       ->{strtolower($endpoint->method)}($url, $payload);
   ```
4. Time with `microtime(true)` deltas.
5. On response/exception, persist `api_endpoint_runs` row with
   `Authorization` redacted to `Bearer ****<last4>`.
6. Apply FIFO pruning: keep latest 50 unpinned per endpoint.

### 3.5 Server-side dry-run middleware

New middleware `App\Http\Middleware\DryRunTransaction`, registered on the
tenant API route group.

```
public function handle(Request $request, Closure $next)
{
    if ($request->header('X-Tester-Dry-Run') !== '1'
        || ! in_array($request->method(), ['POST','PUT','PATCH','DELETE'], true)) {
        return $next($request);
    }

    return DB::transaction(function () use ($request, $next) {
        $response = $next($request);
        DB::rollBack();          // always roll back
        $response->headers->set('X-Tester-Dry-Run', 'rolled-back');
        return $response;
    });
}
```

Notes:
- Only honors the header when accompanied by a valid
  `X-Tester-Signature` (HMAC-SHA256 of `X-Tester-Run-Id` with
  `config('app.key')`). The runner sets both headers; arbitrary clients
  cannot forge them, so dry-run mode is inert in prod for non-tester
  traffic.
- Outbound side effects (queue jobs, file writes, emails) are NOT
  rolled back. Combined with log-only drivers in section 3.2, this is
  acceptable for the tester's intended use.

---

## 4. UI/UX

### 4.1 Sidebar IA

New top-level group "System" in superadmin sidebar; first child "APIs"
linking to `/superadmin/system/apis`. Designed to absorb future operator
tools.

### 4.2 Page composition

Single Livewire page `App\Livewire\Superadmin\System\Apis\ApisPage`,
rendering nested Livewire components:

```
ApisPage
├── EndpointTree         (left rail, 240px)
└── EndpointWorkspace    (main pane)
    ├── DocsTab
    ├── TryItTab
    ├── HistoryTab
    └── FixturesTab
```

State synced via Livewire URL params: `?endpoint={id}&tab={tab}`.

### 4.3 Left rail — `EndpointTree`

- Top: search input (debounced, filters by name/uri/tag).
- Below: collapsible groups by `tag`. Each group shows count.
- Each row: method badge (color-coded: GET=blue, POST=green, PUT/PATCH=amber,
  DELETE=red) + URI. Selected row highlighted.
- "Sync now" button at bottom; runs `apis:sync` via job, polls.
- Orphaned endpoints rendered with strikethrough + warning icon.

### 4.4 Workspace — sticky header

Always visible:
- `METHOD /api/v1/...` (large, copyable)
- Tag breadcrumb (`Members › Show`)
- Auth-required pill (lock icon + role list)
- Last-run pill: `200 · 134ms · 2m ago` (clickable → opens History tab to
  that row)
- Tab strip: Docs | Try It | History | Fixtures

### 4.5 Docs tab

Read-mode default. Edit button toggles edit mode (markdown textarea + save).

Sections:
- Description (rendered markdown)
- Auth requirements (icon + role list)
- Path / Query / Body schema tables (rows from `request_rules` + per-field
  human description from a JSON sub-structure; columns: name, type,
  required, validation, description)
- Example request: cURL block (auto-generated from pinned 2xx fixture) +
  JSON body block, both with copy buttons
- Example response: pretty JSON viewer of pinned 2xx fixture
- Error catalog: collapsed list of pinned non-2xx fixtures

### 4.6 Try It tab

- "Run as" dropdown populated from `tenant_test_credentials` + `Anonymous` +
  `Custom token...` (reveals input)
- Path params: auto-generated form fields (one per `{param}`)
- Query params: editable key/value rows
- Body: CodeMirror 6 in JSON mode, JSON-lint feedback inline. Prefilled from
  the selected fixture's `request_payload` if present, else from
  `request_rules` scaffold (a JSON object with empty values).
- Headers: editable key/value list. Auto-injected headers
  (`Authorization`, `Accept`, `X-Tester-Run-Id`) shown as read-only chips
  with a "+" to override.
- Toggles: "Dry run" (sends `X-Tester-Dry-Run: 1`), "Pretty response"
- Big "Send" button. Spinner inline while pending.

#### Response panel (appears below Send)

- Status pill (color by class: 2xx green, 3xx blue, 4xx amber, 5xx red),
  HTTP version, time (ms), size (bytes)
- Sub-tabs: Body | Headers | Raw | Diff vs Fixture
  - **Body**: collapsible JSON tree. Hover any node → "Copy value", "Copy
    path" (e.g. `data.member.profile.email`).
  - **Headers**: key/value table, copyable.
  - **Raw**: monospace dump.
  - **Diff vs Fixture**: side-by-side diff against the matching pinned
    fixture for the same status code (if any).
- Action buttons:
  - Copy as cURL
  - Copy URL
  - Copy body
  - Save as fixture (prompts name + status code, writes to
    `api_endpoint_fixtures`)
  - Pin to history (sets `pinned = true` on the run row)

### 4.7 History tab

- Table of last N runs: status (colored), time ago, by-whom, run-as,
  duration, dry-run flag, pinned flag.
- Click row → expands inline showing full request/response, with
  "Set as fixture" and "Pin/unpin" actions.
- Bulk actions: pin selected, prune older than X days (admin only).

### 4.8 Fixtures tab

- List of pinned canonical responses grouped by status code.
- Add fixture (manual, for cases that can't be reproduced live), edit
  fixture, delete fixture.
- Notes field for human context ("returned when membership has lapsed").

### 4.9 Frontend libraries

- Alpine.js — already in stack via Livewire 3.
- Prism.js — JSON syntax highlighting in read-only views (CDN-pinned).
- CodeMirror 6 — editable JSON body in Try It tab. Loaded only on the
  Apis page (Vite dynamic import).
- Tailwind 4 — already in stack.
- One new Blade component `<x-copy-button :text="..." :label="...">`
  wrapping `navigator.clipboard.writeText()` + 1.2s success toast.

---

## 5. Discovery & Docs Sync

### 5.1 Artisan command `apis:sync`

```
php artisan apis:sync
    [--prune-orphans]     // hard-delete rows orphaned > 90 days
    [--dry-run]           // print diff, don't write
```

Logic:
1. `$routes = Route::getRoutes();`
2. Filter to tenant API: route name starts with `tenant-api.` OR uri starts
   with `api/v1/`.
3. For each route, derive:
   - `tag`: take controller class FQCN, split by `\`, take the segment
     after `Api\V1\`. Fallback: route name prefix.
   - `auth_required`: `in_array('auth:sanctum', $middleware)`.
   - `path_params`: regex extract `{param}` tokens from URI.
   - `request_rules`: reflection lookup of controller method's
     `FormRequest` parameter, instantiate via container, call `rules()`,
     catch & log on failure (rules become null).
   - `summary`: first sentence of method's PHPDoc `@return` + summary line.
4. Upsert by `(method, uri)`. Routes present in DB but not in
   `Route::getRoutes()` → set `is_orphaned = true` (don't delete; preserves
   run history).
5. Set `last_synced_at = now()`.

### 5.2 Hook into deploy

Append to `deploy.sh` after `php artisan migrate --force`:
```
docker compose exec php php artisan apis:sync
```

### 5.3 Initial description seed

`ApiEndpointDescriptionsSeeder` — runs after first `apis:sync`. Hardcoded
map of `(method, uri) → description markdown` covering every current
`tenant-api.php` endpoint (315 lines, grouped by tag). Idempotent:
re-running only updates `description` where current value is null or
matches a previous seed marker (`{{auto-seeded}}`), so manual edits are
not clobbered.

---

## 6. Testing

Feature tests under `tests/Feature/Superadmin/Apis/`:

- `ApiSyncCommandTest`
  - Discovers a known tenant route.
  - Derives tag from controller namespace.
  - Idempotent on rerun (no duplicate rows).
  - Marks vanished routes `is_orphaned = true` rather than deleting.
- `ApiTestRunnerTest` (uses `Http::fake()`)
  - Auth header is injected for `run_as = staff`.
  - Persisted `request_headers` redact bearer to last 4 chars.
  - `X-Tester-Run-Id` set; `X-Tester-Signature` is correct HMAC-SHA256
    of the run-id with `app.key`.
  - Dry-run header is set when `dryRun = true`.
  - On HTTP exception, run row is created with status 0 + error_message.
- `EndpointWorkspaceTest` (Livewire)
  - Selecting endpoint loads schema.
  - Submitting Try It calls runner with expected args.
  - History list refreshes after send.
- `TenantSystemFlagTest`
  - `TenantTable` hides delete button when `is_system = true`.
  - `TenantDetail` shows "System" badge.
- `FixturePinningTest`
  - Pin run → fixture row created with provenance.
  - FIFO prune respects `pinned = true`.
- `DryRunTransactionTest`
  - POST with `X-Tester-Dry-Run: 1` and valid signature → DB rolled back.
  - Same header without signature → ignored, transaction commits as
    normal (defense against header forgery in prod).

---

## 7. Rollout

1. Ship migration: 4 new tables (`api_endpoints`, `api_endpoint_runs`,
   `api_endpoint_fixtures`, `tenant_test_credentials`) + `is_system`
   column on `tenants`.
2. Run `php artisan db:seed --class=ApiTesterTestTenantSeeder`
   (creates / flags `test.fewaoms.com`, seeds users + log-only drivers).
3. Run `php artisan apis:sync`.
4. Run `php artisan db:seed --class=ApiEndpointDescriptionsSeeder`.
5. Run `php artisan apis:rotate-test-credentials` to mint initial tokens.
6. Deploy. CI/CD adds `apis:sync` to post-deploy hook in `deploy.sh`.
7. Operator note added to `docs/50-ops/api-tester.md`: "If a new endpoint
   appears as 'Undocumented', `apis:sync` runs automatically on deploy.
   Add a description by clicking Edit in the Docs tab."

---

## 8. Permissions & Audit

- Route `/superadmin/system/apis` requires `superadmin` middleware
  (already in use across superadmin routes).
- Every test run records `ran_by_admin_user_id`.
- Token rotations append to existing `tenant_secret_audits` table.
- The dry-run signature requirement means the header is inert in prod
  unless the runner (a superadmin process) signed it.

---

## 9. Out-of-scope / future work

- Central API surface (`api.php`) — design extensible via `tag` filtering
  but not implemented in phase 1.
- OpenAPI export — could be added later by serializing `api_endpoints` +
  fixtures into a Swagger doc.
- Customer-facing API docs portal — not this project; this is internal.
- Automated regression diffs (run the whole catalog nightly, alert on
  drift) — could be built on top of `ApiTestRunner` later.
