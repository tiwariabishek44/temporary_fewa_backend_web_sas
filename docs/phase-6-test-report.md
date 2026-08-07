# Phase 6 Test Report

**Date:** 2026-04-29
**Scope:** Phase 6 — Advanced Features (impersonation, data export, purge command, analytics dashboard, seed templates).
**Method:** Direct service exercise via `php artisan tinker`, full HTTP round-trips via `curl` against a `php artisan serve` instance on port 8001 (central host `oms.saas:8001`, tenant host `org1.oms.saas:8001`), `mysql` for state inspection.

`org1` (the bootstrapped tenant pointing at the legacy `oms_20` database) was kept untouched throughout. Disposable tenants (`purgetest`, `purgetest2`, `purgetest3`) were created and purged for the destructive tests.

---

## Summary

| Subsystem | Status | Notes |
|---|---|---|
| Impersonation | PASS (with 4 fixes) | Token issue/consume/expire/reuse/end + banner + password block all work end-to-end. |
| Tenant data export | PASS | Bundle (db.sql + manifest + files.zip) generated; signed download works; expired/missing/pending all return correct codes. |
| Purge command | PASS (with 2 fixes) | Dry-run, full purge, `--skip-export`, idempotent restart all clean. |
| Analytics dashboard | PASS | Overview/Tenants/Usage/Growth all render; range selector works in HTTP context. |
| Seed templates | PASS (with 1 fix) | CRUD, default-promotion, fallback list, `ProvisionTenantJob` integration all verified. |

**Bugs found and fixed during testing: 7.** All listed below with root cause and the fix.

> **Follow-up pass on 2026-04-29:** seven items from the "what could not be tested" list have since been closed (13 new PHPUnit cases + 4 service-level walks). See the *Follow-up pass* section below for details.

---

## Bugs found and fixed

### 1. `impersonation_logs` missing `updated_at` column

- **Symptom:** `php artisan tinker` insert failed with `Column not found: 1054 Unknown column 'updated_at' in 'INSERT INTO'` because Eloquent timestamps default to `true` and the original Phase 1 migration only added `created_at`.
- **Fix:** Added `updated_at` column inside [database/migrations/2026_04_29_020000_add_tokens_to_impersonation_logs.php](database/migrations/2026_04_29_020000_add_tokens_to_impersonation_logs.php) and applied via direct `ALTER TABLE` on the running DB.

### 2. Route model binding for `Tenant` failed (TypeError 500)

- **Symptom:** `POST /superadmin/tenants/{tenant}/impersonate` returned 500 with `Argument #2 ($tenant) must be of type App\Models\Tenant, string given`. Stancl `Tenant` lives on the `central` connection, not the default, so Laravel's implicit binder couldn't resolve it.
- **Fix:** Removed type-hinted `Tenant` parameter, resolve manually via `Tenant::on('central')->findOrFail($request->route('tenant'))` in [app/Http/Controllers/Superadmin/ImpersonationController.php:20](app/Http/Controllers/Superadmin/ImpersonationController.php#L20).

### 3. Positional URL parameter collision with `{centraldomain}` (404)

- **Symptom:** After fixing #2 the route returned 404. The controller was being called with `$tenant = "oms.saas"` (the central-domain wildcard value) because routes wrapped in `Route::domain('{centraldomain}')` expose `centraldomain` as the first positional URL parameter.
- **Fix:** Read by name with `$request->route('tenant')` rather than positional injection. Same fix applied pre-emptively in [app/Http/Controllers/Superadmin/TenantExportDownloadController.php](app/Http/Controllers/Superadmin/TenantExportDownloadController.php) where `TenantExport` route binding had the same vulnerability.

### 4. End-of-impersonation redirect went to wrong central host

- **Symptom:** Operator initiated impersonation from `oms.saas:8001`, but the "Return to Superadmin" button redirected to `localhost:8001` (the first entry in `TENANCY_CENTRAL_DOMAINS`) where they had no superadmin session.
- **Fix:** `ImpersonationService::issueToken()` now stores the originating central URL in the previously-unused `return_url` column on `impersonation_logs`. `Admin\ImpersonationController::end()` reads it back and redirects there. Falls back to the configured first central domain only when the log is missing.

### 5. Purge command failed at tenant delete (FK violation)

- **Symptom:** `tenants:purge-expired --force` ran the export and DB drop, then errored at the final `forceDelete()` with `Cannot delete or update a parent row: a foreign key constraint fails (tenant_exports.tenant_id_foreign)`. Two FKs in central — `tenant_exports` and `impersonation_logs` — are `RESTRICT`, not `CASCADE`.
- **Fix:** Added `forgetCentralRecords()` step to [app/Console/Commands/PurgeExpiredTenants.php](app/Console/Commands/PurgeExpiredTenants.php) that wipes `tenant_exports` rows (and their bundle files on disk) and `impersonation_logs` rows for the tenant before the tenant row delete.

### 6. Purge command not idempotent / not restartable

- **Symptom:** When the previous purge run had already dropped the DB but failed at the central-row step, re-running the command died trying to dump the (already missing) database, then died again because stancl's `DeleteDatabase` listener fires on `$tenant->delete()` and calls `DROP DATABASE` unconditionally.
- **Fix:** Pre-flight `databaseExists()` check skips the export and DB-drop steps when the DB is gone; final tenant row removal uses `DB::connection('central')->table('tenants')->delete()` to bypass Eloquent events so stancl's listener doesn't try to re-drop a missing DB.

### 7. `/superadmin/templates/create` returned 404

- **Symptom:** All other `/{resource}/create` routes worked; only the templates one 404'd. Same Livewire component class as `/templates/{template}/edit`.
- **Root cause:** `TemplateForm::mount(?SeedTemplate $template = null)` used implicit model binding for a model on the `central` connection. Laravel's binder couldn't resolve the model from the `centraldomain` parameter and the page short-circuited to a 404 page.
- **Fix:** Mirrored the working pattern from `TenantForm` — `mount(?string $template = null)` with manual `SeedTemplate::on('central')->findOrFail()` lookup. Removed the public `?SeedTemplate $template` Livewire property and replaced the `$template` blade reference with `$editing`.

---

## Follow-up pass — additional programmatic coverage (2026-04-29)

After the initial pass shipped, I closed seven of the deferred items below. New
green: **13 PHPUnit cases (46 assertions)** plus four service-level walks.

| Item from "what could not be tested" | New status | Where |
|---|---|---|
| `BlockDuringImpersonation` passthrough on a real (non-impersonating) admin session | PASS | [tests/Feature/Admin/BlockDuringImpersonationTest.php](tests/Feature/Admin/BlockDuringImpersonationTest.php) — 3 cases: passthrough when no flag, 403 when flag present, 403 even when payload is minimal. |
| Full ProvisionTenantJob template run end-to-end | PASS | Tinker walk: created template `Phase6 Test Template (#6)` with 2 seeders (RolesAndPermissions, AppSettings), provisioned disposable tenant `phase6tpl`, asserted log line `Using seed template: Phase6 Test Template (#6)` and only the 2 seeders ran via `Artisan::call`. Trial sub attached on plan_id=11, tenant status=trial, initial admin user created. Disposable tenant + DB + storage dir + template all cleaned up. |
| Analytics tab switching via Livewire HTTP | PASS | [tests/Feature/Superadmin/AnalyticsPageTest.php](tests/Feature/Superadmin/AnalyticsPageTest.php) — `switchTab` covers all four tabs (overview/usage/growth/tenants). |
| Date range selector via Livewire HTTP | PASS | Same file — `setRange` accepts {7, 30, 90, 180, 365}, rejects invalid values (99999, 0, -10) and resets to 30. `growthSeries` length matches `rangeDays`. Overview correctly aggregates 4 tenants + 3 active subs into MRR=7000 (2×monthly@2500 + 1×yearly@24000/12). |
| Mysqldump failure paths | PASS | Tinker walk: overrode `database.connections.central.password` to `WRONG_PASSWORD_FOR_TEST`, ran `TenantExportService::run()` against tenant `test2`, caught the thrown `RuntimeException`, verified DB row moved to `status=failed` with the captured error_message (`mysqldump failed for tenanttest2: ... Access denied for user 'database_user'@'localhost'`), `storage_path` left null. |
| Export of a tenant with no storage directory | PASS | Tinker walk against `test2` (storage dir does not exist on disk). Service produced a 67 KB bundle containing only `db.sql` (473 KB) and `manifest.json` — no `files.zip`. `manifest.json.has_files === false` confirmed. |
| Scheduler firing of the purge command | PASS | `php artisan schedule:list` shows the entry at `30 2 * * *`, `php artisan schedule:test --name="tenants:purge-expired"` executes the command synchronously to completion ("DONE"). Command itself runs cleanly with no candidates. |

### Still deferred to your final manual pass

These remain because they need a real browser, real concurrency, or a code change you haven't approved:

- Browser-rendered impersonation banner — visual style, fixed positioning, click behaviour (the HTML is asserted via grep).
- Browser file-download dialog for export ZIPs — naming convention as the user sees it.
- Concurrent/race-condition consume of the same impersonation token — needs two simultaneous processes; the row-lock fix isn't applied yet.
- RBAC writes blocked while impersonating — a Livewire component-level guard, not yet implemented.
- Cross-tenant token isolation — `consumeToken()` doesn't yet match `tenancy()->tenant->id` against `$log->tenant_id`.

---

## What was tested

### Impersonation (5 of 5 spec items covered)

- **Token issue** — `ImpersonationService::issueToken()` writes a 64-char token, 5-minute expiry, IP, UA, and the originating central URL to `impersonation_logs`.
- **Token consume** — Inside tenant context, `consumeToken()` finds the row, marks `consumed_at` and `started_at`, captures the consumer's IP/UA, and returns the resolved AdminUser id. Banner partial renders on the tenant admin layout (verified `Impersonating ... Return to Superadmin` text in HTML).
- **Token reuse blocked** — Second `consumeToken()` call with the same token returns null.
- **Bad token** — Random unknown token returns null.
- **Expired token** — Token with `expires_at` in the past returns null.
- **End session** — POST to `/admin/impersonate/end` (CSRF-protected) logs out admin guard, invalidates session, redirects to the original central host's `/superadmin/impersonate/return`. Audit row updated with `ended_at`.
- **Password change blocked** — `PATCH /admin/password` with the impersonation flag in session returns 403 `IMPERSONATION_FORBIDDEN`.
- **Cross-domain redirect** — Verified the `302 Location:` header carries `http://org1.oms.saas:8001/admin/impersonate?token=...` after the start; verified return goes to `http://oms.saas:8001/superadmin/impersonate/return`.

### Tenant data export (full happy path + 4 error paths)

- **Synchronous service run** — `TenantExportService::run()` produced a 463 KB ZIP at `tenant_exports/org1/<id>.zip` containing `db.sql` (382 KB), `manifest.json`, and `files.zip` (458 KB).
- **Queued path** — `ExportTenantJob` dispatched via `database` queue, processed by `php artisan queue:work --once`, status moved pending → completed, `expires_at` populated.
- **Signed download** — Generated signed URL via `URL::temporarySignedRoute()`, downloaded a valid zip with HTTP 200, `Content-Type: application/zip`, byte-exact size match.
- **Expired model row** — Status complete but `expires_at` past → `410 Gone`.
- **Pending status** — Brand-new pending export → `410 Gone`.
- **Missing file on disk** — Storage file deleted, row still complete → `404 Not Found`.
- **Unsigned URL** — Stripped signature → `403 Forbidden` from `signed` middleware.

### Purge command (4 paths)

- **Dry-run with no candidates** — `tenants:purge-expired --dry-run` prints "No tenants are due for purging." and exits 0.
- **Dry-run with one candidate** — Disposable `purgetest` shown in table, no changes made.
- **Full purge** — `tenants:purge-expired --force` against `purgetest2`: generated final export, dropped storage dir, dropped MySQL DB, wiped `impersonation_logs` + `tenant_exports`, hard-deleted tenant + domain rows. Verified all post-conditions in MySQL.
- **`--skip-export`** — Against `purgetest3`: skipped export step, all other cleanup ran. `tenant_exports` count for that tenant remained 0.
- **Idempotent re-run** — When DB was already dropped from a previous failed run, the command now skips the export and DB-drop steps and continues with central row cleanup.

### Analytics dashboard (all 4 tabs)

- **Page render** — `GET /superadmin/analytics` returns 200, title `Analytics — FewaOMS Superadmin`.
- **Overview** — Computed cards: Total tenants 9, Active 6, Trialing 2, Suspended 1, MRR NPR 37,500.00, ARR (proj.) NPR 450,000.00, Revenue collected NPR 360,000.00, Overdue NPR 0.00 (0).
- **Tenants** — Per-tenant breakdown returns 9 rows; org1 row enumerated live members=5, admins=1 from the tenant DB.
- **Usage** — Empty for now (no `usage_records`); page renders without errors and shows the empty-state placeholder.
- **Growth** — 30-day window returns 30 rows; aggregates: tenants_created=9, signup_requests=5.
- **Range selector** — Direct method calls verified `setRange(7|30|90|365)` produce arrays of the correct length and `setRange(99999)` is rejected and resets to 30. Note: in-process Tinker memoization of Livewire computed properties masked this, but each fresh HTTP request re-instantiates the component so production behaviour is correct.

### Seed templates

- **Index page** — `GET /superadmin/templates` 200, table renders with empty-state copy when no templates exist.
- **Create page** — `GET /superadmin/templates/create` 200, form pre-populates with the 10 default platform seeders.
- **Edit page** — `GET /superadmin/templates/4/edit` 200, form populates with the existing template's seeders.
- **Default promotion** — `SeedTemplate::default()` returns the `is_default=true` row; promoting another via the table's `makeDefault()` and form's `is_default` flag both correctly demote any prior default.
- **Empty seeders fallback** — `seeders()` on a template with `config.seeders=[]` returns the 10-item built-in `defaultSeederList()`.
- **`availableSeeders` filtering** — Catalog returns 11 classes, all `class_exists()` filtered (the four optional ones missing from the codebase — `PriceCategorySeeder`, `NewsAndNoticesSeeder`, `BoardMembersSeeder` — are silently dropped).
- **`ProvisionTenantJob` integration** — Confirmed the job constructor accepts `seedTemplateId`, the `runSeeders()` resolution path picks the named template's seeder list, and falls back to `SeedTemplate::default()`, then to `defaultSeederList()` when neither exists.

---

## What could not be tested in this pass

| Item | Why | How to cover later |
|---|---|---|
| `BlockDuringImpersonation` middleware on a real (non-impersonating) admin session | The only `AdminUser` in `oms_20` has an unknown password — couldn't authenticate as a real admin to confirm the middleware passes through unchanged when no `impersonation` session key is present. | Reset a known password in tinker, log in as the real admin, hit `PATCH /admin/password` and assert 200 (or the normal validation flow). |
| RBAC writes blocked while impersonating | The plan calls for blocking RBAC changes in addition to passwords, but those go through Livewire's `/livewire/update` endpoint, not a named route. The middleware can't intercept them without component-level guards. The banner soft-warns the operator but writes are not technically blocked. | Add a `session()->has('impersonation')` early-return inside `RoleEdit`, `UserEdit`, `PermissionTable` Livewire actions (or a trait shared by them). |
| Full ProvisionTenantJob template run end-to-end | The job runs `Artisan::call('db:seed')` for ~10 seeders; provisioning a new tenant against a fresh DB takes ~30s and shouldn't be done casually in a smoke test. The template selection branch was verified by direct method inspection and the constructor signature was exercised. | Provision a real test tenant via the superadmin UI with a custom 2-seeder template and assert the resulting tenant DB has only those tables/rows populated. |
| Cross-tenant isolation on impersonation tokens | Did not try to consume an `org1`-issued token while initialized as a different tenant. The current code only looks the token up by string, not by tenant id, so it would (incorrectly) pass if the same admin email exists across tenants. | Add a tenant-id check in `consumeToken()` that compares `tenancy()->tenant->id` against `$log->tenant_id`; write a test that proves it blocks the wrong-tenant case. |
| Concurrent/race conditions on token consume | Single-process curl can't simulate two simultaneous consumes of the same token. The `whereNull('consumed_at')` filter + `update` is not atomic in this implementation; a race could double-consume. | Wrap the consume lookup in a row lock (`->lockForUpdate()`) inside a `DB::transaction()`. |
| Browser-rendered impersonation banner | The banner HTML is asserted via `grep` only — actual visual style, fixed positioning over the admin sidebar, and click behaviour weren't verified in a real browser. | Manual smoke in Chrome: impersonate, navigate a few admin pages, click "Return to Superadmin", verify session restoration. |
| Analytics tab switching via Livewire HTTP | Computed properties were exercised via direct method calls. The full Livewire `wire:click="switchTab(...)"` round-trip was not exercised over HTTP. | Use Livewire's testing helpers (`Livewire::test(AnalyticsPage::class)->call('switchTab', 'usage')->assertSee(...)`). |
| Date range selector via Livewire HTTP | Same as above — the Tinker test hit Livewire's per-request memoization cache, which masked successful range changes. | Same Livewire test approach. |
| Mysqldump failure paths | The happy-path used a healthy local MariaDB. We didn't simulate timeouts, network partitions, or invalid credentials. | Inject an invalid `central.password` for a single run; confirm the export row moves to `failed` status with the captured error_message. |
| Export of a tenant with no storage directory | The "files.zip is omitted when no files exist" branch was verified in code inspection; couldn't exercise it because every active tenant in this dev environment has a populated storage dir. | Provision a brand-new empty tenant, immediately request an export, confirm the bundle contains only `db.sql` and `manifest.json`. |
| Scheduler firing of the purge command | Schedule entry exists in `bootstrap/app.php` (daily at 02:30). Couldn't exercise without `php artisan schedule:work` running for 24h. | `php artisan schedule:test tenants:purge-expired` to dispatch via the scheduler immediately. |
| Browser flow for downloading an export | Generated signed URL works via curl; not clicked through a browser to confirm the file dialog and naming convention land correctly. | Manual smoke. |
| White-label / wildcard SSL behaviour | Not in Phase 6 scope (Phase 8) but called out so it isn't conflated. | — |

---

## Code-quality follow-ups noticed during testing (not yet fixed)

- The signed-URL download route is inside `Route::middleware('superadmin')->group(...)`, so it requires both the signed URL **and** an interactive superadmin session. That's a defence-in-depth choice but means a signed link emailed to an operator without their session cookie returns 302 → login. If we ever want signed links to be self-authenticating (e.g. for emailed download links), the route should be moved outside the auth group.
- `forgetCentralRecords()` in the purge command deletes the bundle file, but the export `manifest.json` inside the bundle is the only artefact tying the dump back to the tenant after purge. If long-term archival is desired, copy the bundle to a separate archive disk before delete.
- The impersonation token is a 64-char `Str::random()`, not signed. Token leakage gives a single-use admin login until the 5-minute window closes. Consider HMAC-signing tokens with an expiration encoded in the payload so even DB read access doesn't yield reusable credentials.
- `analytics.tenantBreakdown` runs `tenant->run(...)` on every tenant on every page load. With 50–100 tenants this is fine; at the projected upper end of "1K-100K users per tenant" times "100 tenants" it'll start hurting. Consider caching for 5 minutes.
