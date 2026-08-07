# Accounting Module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use `superpowers:subagent-driven-development` (recommended) or `superpowers:executing-plans` to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. **Do not start coding until the user gives explicit go-ahead with theme/UI direction.**

**Goal:** Ship a tenant-scoped Accounting module: a cashbook-style ledger that tracks income and expenses with categories, attachments, charts and reports — and auto-mirrors existing membership payments as income.

**Architecture:** Two new tenant-DB tables (`accounting_categories`, `accounting_transactions`); settings keys reuse the existing `app_settings` table. Eloquent models + factories. Four services centralise behaviour: `TransactionService`, `MirrorMembershipPaymentService`, `CategoryService`, `AccountingReportQuery`. Admin UI is Livewire (no REST API in v1). Membership integration uses two new events (`PaymentSucceeded`, `PaymentReversed`) wired to `MirrorMembershipPaymentListener`. ApexCharts becomes the first JS chart library, chunked to the accounting pages only.

**Tech stack:** Laravel 12, Livewire 3, MySQL, Tailwind 4, PHPUnit, Pint. Tests use `Tests\Concerns\RefreshTwoDatabases`.

**Spec:** [`docs/superpowers/specs/2026-05-26-accounting-module-design.md`](../specs/2026-05-26-accounting-module-design.md)

**Module key:** `accounting` (category: Finance, plan capability: `finance`)

---

## File Plan

**New files (~46):**

```
web/
├── config/modules.php                                                       # MODIFY (add 'accounting' entry)
├── database/
│   ├── factories/
│   │   ├── AccountingCategoryFactory.php
│   │   └── AccountingTransactionFactory.php
│   ├── migrations/tenant/
│   │   ├── 2026_05_26_120000_create_accounting_categories_table.php
│   │   └── 2026_05_26_120001_create_accounting_transactions_table.php
│   └── seeders/
│       ├── AccountingPermissionsSeeder.php
│       └── AccountingSystemCategoriesSeeder.php
├── app/
│   ├── Models/
│   │   ├── AccountingCategory.php
│   │   └── AccountingTransaction.php
│   ├── Events/
│   │   ├── PaymentSucceeded.php
│   │   └── PaymentReversed.php
│   ├── Listeners/Accounting/
│   │   └── MirrorMembershipPaymentListener.php
│   ├── Services/Accounting/
│   │   ├── TransactionService.php
│   │   ├── MirrorMembershipPaymentService.php
│   │   ├── CategoryService.php
│   │   └── AccountingReportQuery.php
│   ├── Console/Commands/
│   │   └── AccountingBackfillMembershipIncome.php
│   ├── Livewire/Admin/Accounting/
│   │   ├── Dashboard.php
│   │   ├── TransactionTable.php
│   │   ├── TransactionForm.php
│   │   ├── CategoryManager.php
│   │   ├── ReportPage.php
│   │   └── Settings.php
│   ├── Http/Controllers/                                                    # MODIFY PrivateFileController
│   │   └── PrivateFileController.php
│   └── Providers/EventServiceProvider.php                                   # MODIFY (wire listener)
├── resources/
│   ├── js/accounting-charts.js                                              # NEW (Vite entry)
│   └── views/
│       ├── components/chart/
│       │   ├── line.blade.php                                               # NEW <x-chart.line>
│       │   └── donut.blade.php                                              # NEW <x-chart.donut>
│       ├── livewire/admin/accounting/
│       │   ├── dashboard.blade.php
│       │   ├── transaction-table.blade.php
│       │   ├── transaction-form.blade.php
│       │   ├── category-manager.blade.php
│       │   ├── report-page.blade.php
│       │   └── settings.blade.php
│       └── layouts/dashboard.blade.php                                      # MODIFY (sidebar group)
├── routes/tenant-web.php                                                    # MODIFY (admin routes)
├── lang/
│   ├── en/accounting.php
│   └── ne/accounting.php
├── package.json                                                             # MODIFY (apexcharts)
└── vite.config.js                                                           # MODIFY (chunk split)
```

**Test files (13):**

```
tests/
├── Feature/
│   ├── Modules/AccountingModuleGatingTest.php
│   ├── Livewire/Admin/Accounting/
│   │   ├── DashboardTest.php
│   │   ├── TransactionFormTest.php
│   │   ├── CategoryManagerTest.php
│   │   └── ReportPageTest.php
│   ├── Listeners/MirrorMembershipPaymentListenerTest.php
│   ├── Console/AccountingBackfillCommandTest.php
│   └── Storage/AccountingReceiptAccessTest.php
└── Unit/
    ├── Services/Accounting/
    │   ├── TransactionServiceTest.php
    │   ├── MirrorMembershipPaymentServiceTest.php
    │   └── AccountingReportQueryTest.php
    └── Models/
        ├── AccountingCategoryTest.php
        └── AccountingTransactionTest.php
```

---

## Phase 0 — Pre-flight (no code change; verify env)

- [ ] Confirm worktree on branch `feature/accounting-module` (already created)
- [ ] Confirm `feature/theme-layout-revamp` is the active theme branch — coordinate styling so they don't fight
- [ ] User provides: visual theme direction (colours, density, chart palette), default landing route, any v1 receipt-requirement rule, public-website surface yes/no

## Phase 1 — Schema, models, factories (TDD-first)

- [ ] Write `tests/Unit/Models/AccountingCategoryTest.php` — fillable, casts, scopes (`active`, `ofType`, `ordered`), `parent` relationship, `children`, `transactions`, system-row protection
- [ ] Write `tests/Unit/Models/AccountingTransactionTest.php` — fillable, casts, relationships (`category`, `paymentMethod`, `receiptFile`, `sourcePayment`, `recordedBy`), `notVoided` scope, `inDateRange` scope
- [ ] Create migration `2026_05_26_120000_create_accounting_categories_table.php` per spec § Data model
- [ ] Create migration `2026_05_26_120001_create_accounting_transactions_table.php` per spec § Data model (incl. unique partial index on `(source, source_payment_id)`)
- [ ] Create models: `AccountingCategory`, `AccountingTransaction`
- [ ] Add `accountingMirror()` HasOne relationship on `Payment` model (`source_payment_id` reverse lookup)
- [ ] Create factories
- [ ] Run model tests — green
- [ ] `vendor/bin/pint` on new files

## Phase 2 — Module registry + permissions + seeders

- [ ] Add `accounting` entry to `config/modules.php` per spec § Module registry
- [ ] Create `AccountingPermissionsSeeder` (idempotent — `updateOrCreate` + `syncWithoutDetaching` to superadmin role)
- [ ] Create `AccountingSystemCategoriesSeeder` (idempotent — 7 income + 10 expense; bilingual EN/NE)
- [ ] Hook both seeders into the module install pipeline (`ModuleStateService::setInstalled` or wherever loans-style hooks live — verify existing pattern)
- [ ] Write `tests/Feature/Modules/AccountingModuleGatingTest.php` — install via `ModuleStateService`, assert routes 404 when uninstalled, sidebar item hidden when uninstalled, permission middleware enforces
- [ ] Run — green

## Phase 3 — Services (pure business logic, no UI yet)

- [ ] Write `tests/Unit/Services/Accounting/TransactionServiceTest.php` — `create` (manual; validation; record audit), `update` (rejects mirrored rows), `void` (sets `voided_at`, `void_reason`; rejects if already voided)
- [ ] Implement `TransactionService`
- [ ] Write `tests/Unit/Services/Accounting/MirrorMembershipPaymentServiceTest.php` — `mirror($payment)` creates row; idempotent (second call no-ops via unique index); `void($payment)` flips `voided_at`
- [ ] Implement `MirrorMembershipPaymentService`
- [ ] Write `tests/Unit/Services/Accounting/AccountingReportQueryTest.php` — `metrics(filters)` (income / expense / net / counts), `byCategory(filters)` (group + sort), `byMonth(filters)` (12-row rolling), `transactions(filters)` (cursor + sort)
- [ ] Implement `AccountingReportQuery`
- [ ] Implement `CategoryService` (create/update/reorder, system-row protection)
- [ ] Run unit tests — green
- [ ] `vendor/bin/pint`

## Phase 4 — Events & listener (membership mirror wiring)

- [ ] Write `tests/Feature/Listeners/MirrorMembershipPaymentListenerTest.php` — listener mirrors on `PaymentSucceeded`; voids on `PaymentReversed`; respects `accounting.include_membership_income = false`; respects module-not-installed (no-op, no exception); idempotent across re-fires
- [ ] Create events `PaymentSucceeded`, `PaymentReversed` (each carries the `Payment` model)
- [ ] Extract event dispatch into `InvoiceService::markAsPaid()` and the reversal path (minimal — just `event(new PaymentSucceeded($payment))` after status flip)
- [ ] Implement `MirrorMembershipPaymentListener` (queued; `ShouldQueue` interface; honours module-install + setting check before doing DB writes)
- [ ] Register in `EventServiceProvider`
- [ ] Run listener test — green
- [ ] Regression-run existing membership tests to confirm nothing else broke

## Phase 5 — Backfill command

- [ ] Write `tests/Feature/Console/AccountingBackfillCommandTest.php` — `--dry-run` reports counts; without flag writes rows; idempotent (second run = 0 new rows); `--tenant=all` iterates tenants; per-tenant scoping enforced
- [ ] Implement `php artisan accounting:backfill-membership-income {--tenant= : tenant slug or "all"} {--dry-run}`
- [ ] Manual smoke on a non-prod tenant
- [ ] Run — green

## Phase 6 — Private file authorization

- [ ] Write `tests/Feature/Storage/AccountingReceiptAccessTest.php` — signed URL only resolves for admin with `accounting.view`; expired URL 403; non-existent file 404; cross-tenant request 403 (per `feedback_session_domain_must_be_null.md`)
- [ ] Add `accounting/receipts/{id}` branch to `PrivateFileController` (per spec § Module-to-private-file integration)
- [ ] Run — green

## Phase 7 — Livewire components (TDD per component)

> **Stop here until user provides theme / visual direction.** Components below are scaffolded with theme tokens (`bg-brand-primary`, `text-text`, `border-border`, sharp edges, no `dark:` variants per `feedback_tenant_admin_design_tokens.md`), but final palette/density/typography depend on user input.

### 7a. TransactionForm
- [ ] Write `tests/Feature/Livewire/Admin/Accounting/TransactionFormTest.php` — create income; create expense; required-field validation; receipt upload to private storage; rejects edit of mirrored row
- [ ] Implement `App\Livewire\Admin\Accounting\TransactionForm` + blade
- [ ] Run — green

### 7b. TransactionTable
- [ ] Test — pagination; filters (type, category, date range, payment method, search); export CSV / XLSX shape
- [ ] Implement `TransactionTable` + blade
- [ ] Run — green

### 7c. CategoryManager
- [ ] Test — `CategoryManagerTest`; CRUD; reorder; system-row protection (no delete button rendered); parent picker filters by type and depth
- [ ] Implement `CategoryManager` + blade
- [ ] Run — green

### 7d. Settings
- [ ] Test — fiscal-year start month validates 1–12; include-membership toggle persists; flushes `Settings` cache
- [ ] Implement `Settings` + blade
- [ ] Run — green

### 7e. Dashboard + chart components
- [ ] `npm install apexcharts` (no Vue wrapper)
- [ ] Create `resources/js/accounting-charts.js` — exports `mountLine(elId, data)`, `mountDonut(elId, data)`, `update(elId, data)`, `destroy(elId)`
- [ ] Configure Vite chunk split so the bundle ships only on accounting pages
- [ ] Create Blade components `<x-chart.line>`, `<x-chart.donut>` — use `wire:ignore.self` + Alpine `x-init`, subscribe to `Livewire.on('chart-updated:{id}', …)`
- [ ] Test `DashboardTest` — KPI math; chart data array shape
- [ ] Implement `Dashboard` + blade
- [ ] Run — green
- [ ] Visual smoke in a dev tenant (await user direction)

### 7f. ReportPage
- [ ] Test — filter math matches `AccountingReportQuery`; category drilldown; month-by-month grid; CSV / XLSX export shape
- [ ] Implement `ReportPage` + blade
- [ ] Run — green

## Phase 8 — Wiring (routes, sidebar, i18n)

- [ ] Add route group under `routes/tenant-web.php` with `middleware('module:accounting')`; per-route `admin.permission:` middleware per spec § UI structure
- [ ] Add sidebar group block in `resources/views/layouts/dashboard.blade.php` — conditional on `$modules['accounting'] ?? false`; per-item permission gates
- [ ] Create `lang/en/accounting.php`, `lang/ne/accounting.php` (full key set used in blades + Livewire)
- [ ] Re-run all module gating + sidebar tests
- [ ] `php artisan route:list --name=admin.accounting --columns=Method,URI,Name,Action,Middleware` — verify shape

## Phase 9 — Full-suite regression

- [ ] `composer test` — full suite green
- [ ] `vendor/bin/pint --test` — clean
- [ ] `npm run build` — production assets build, ApexCharts chunk size sanity-check
- [ ] `php artisan migrate:fresh --seed --env=testing` then `php artisan test --filter=Accounting` — green
- [ ] Manual smoke on local dev tenant: install module → seed categories → create income, expense → upload receipt → view dashboard → run report → export CSV → uninstall module → routes 404

## Phase 10 — Merge & deploy (await user signal)

- [ ] Verify branch: `[ "$(git branch --show-current)" = "feature/accounting-module" ]`
- [ ] Stage explicit paths only (never `-A` / `.`)
- [ ] Commit per CLAUDE.md commit format with `Co-Authored-By: Claude` trailer
- [ ] Push & open PR via `gh pr create`
- [ ] Merge to `main` (require `mergeable: MERGEABLE`; UNSTABLE is fine per `feedback_ci_unstable_non_blocking.md`)
- [ ] CLI ff-only sync `production`: `git switch production && git merge --ff-only origin/main && git push origin production` (per `feedback_production_main_sync.md`)
- [ ] Watch deployer logs (production branch auto-triggers actions-runner)
- [ ] Verify on `ncda.fewaoms.com` (install module via superadmin, exercise CRUD, charts, reports)
- [ ] Backfill membership income on the live tenant: `docker exec -u www-data fewaoms-app php artisan accounting:backfill-membership-income --tenant=ncda`
- [ ] Smoke test in real browser (Chrome DevTools MCP) — capture screenshots
- [ ] Report back

---

## Risks & mitigations

| Risk | Mitigation |
|---|---|
| Mirror listener fires before module is installed on new tenants | Listener checks `Settings::isModuleEnabled('accounting')` first; no-ops if false |
| Double-mirror on retry / race | Unique partial index on `(source, source_payment_id)` is the safety net |
| ApexCharts asset weight on non-accounting pages | Vite chunk split — chart bundle loads only on `/admin/accounting/*` |
| Theme drift vs `feature/theme-layout-revamp` | Use theme tokens only; coordinate with that branch before merge |
| Mass i18n strings missing | `lang/en/accounting.php` written first; reviewer checks no literal English in blades |
| View cache permission errors on VPS | Standard fix per `project_view_cache_root_owned.md`; document in PR |

## Sequencing notes

- Phases 1-6 are **back-end only**; UI direction not required
- Phase 7 is the visual layer; **gated on user theme input**
- Subagent parallelism opportunities: phases 1-3 can split (one agent: schema+models, one: services, one: events+listener) once tests are written; phases 7a-7f can mostly run in parallel after 7e (chart infra) lands

## Definition of done

- All 13 test files green
- Module installable / uninstallable on a tenant via existing superadmin flow
- Dashboard renders KPIs and two charts within 500ms on a tenant with 1k transactions
- Mirror creates an income row within 2s of a payment being marked succeeded (queued listener)
- Backfill command is safe to re-run any number of times
- No literal English strings in blade — all via `__()`
- `composer test` green; `vendor/bin/pint --test` clean
- Documentation in `docs/30-modules/accounting.md` matches the shipped behaviour
- Production tenant `ncda` has the module installed and 1 manual + 1 mirrored row verified in browser
