# Accounting Module — Design Spec

**Date:** 2026-05-26
**Status:** Draft — awaiting user theme/UI direction; no implementation yet
**Module key:** `accounting`
**Sector availability:** all (`*`)
**Plan capability:** `finance`

## Purpose

Tenants need a single place to track money in and money out — beyond the membership invoices the platform already captures. Today, FewaOMS only models income through `Invoice` + `Payment` tied to membership renewals; there is no concept of expenses, no manual income (donations, grants, sponsorships, service revenue), no category taxonomy, and no income-vs-expense reporting.

The Accounting module is a **cashbook-style ledger**: income and expense transactions, categorized, with attachments, period totals, and charts. It is designed for non-accountant org staff (treasurers, secretaries) — not as a double-entry general ledger. Existing membership payments auto-flow into it as read-only income rows so staff see one complete picture instead of bouncing between two reports.

## Scope

**In scope (v1)**

- CRUD for income and expense **categories** (admin web)
- CRUD for income and expense **transactions** (admin web)
- Per-transaction receipt/bill **file attachment** (private file via existing `files.private` route)
- **Auto-mirror** of `Payment.status = succeeded` as read-only income transactions (membership income)
- **Reversal handling** — mirror voided when source `Payment` is reversed
- One-shot **backfill command** for existing succeeded payments
- **Dashboard** with KPI cards (this month income / expense / net, this fiscal-year totals) + 2 charts
- **Transactions list** — paginated, filterable (type, category, date range, payment method, search), CSV + XLSX export
- **Reports page** — period summary (this month, fiscal year, custom range) with category drilldown
- **Settings page** — fiscal-year start month, include-membership toggle, dashboard chart range
- Permissions-first RBAC (7 permissions)
- Bilingual EN / NE for all admin-facing strings
- ApexCharts as the new charting library (loaded only on accounting pages)
- Seeded **system categories** (deactivate-only) so the module is usable on day one

**Out of scope (deferred — each can become its own spec later)**

- Double-entry general ledger, chart of accounts, journals
- Profit & loss / balance sheet / trial balance statements
- Multi-currency / FX
- Approval workflows / multi-step posting
- Period close, fiscal-year lock
- Bank reconciliation
- Recurring transactions / scheduled entries
- Tax / VAT computations
- Mobile API (`/api/v1/accounting/*`) — v1 is admin web only
- Dedicated audit log table (existing `recorded_by_admin_user_id` + `voided_at` is the v1 audit trail)
- Public-website surface (treasurer report on org public page) — possible v2

## Module registry

Add to `config/modules.php`:

```php
'accounting' => [
    'name' => 'Accounting',
    'description' => 'Track income and expenses with categories, attachments, reports and charts.',
    'icon' => 'calculator',
    'color' => 'emerald',
    'category' => 'Finance',
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => 'finance',
    'permissions' => [
        'accounting.view',
        'accounting.create',
        'accounting.update',
        'accounting.delete',
        'accounting.view_reports',
        'accounting.manage_categories',
        'accounting.export',
    ],
    'routes' => [
        'admin_prefix' => 'admin/accounting',
    ],
    'version' => '1.0',
    'requires' => [],
],
```

Superadmin panel keeps per-tenant sector / install overrides as it does for every other module. Route gating: `Route::middleware('module:accounting')` per existing convention.

## Data model

All tables live in the **tenant** database. Migrations go in `database/migrations/tenant/`. Bilingual fields use `_en` / `_ne` pairs per the "Bilingual First" rule in `CLAUDE.md`.

### `accounting_categories`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `type` | enum('income','expense') | drives form + report grouping |
| `name_en` | string(150) | required |
| `name_ne` | string(150), nullable | |
| `slug` | string(160), unique | generated via existing `GeneratesUniqueSlugs` concern |
| `parent_id` | nullable fk → self, restrict on delete | one level of nesting, depth capped at 1 in validation |
| `color` | string(7), nullable | hex (`#RRGGBB`) for chart segments |
| `icon` | string(50), nullable | heroicon name; optional |
| `order_index` | unsigned int, default 100 | drag-reorderable |
| `is_active` | bool, default true | |
| `is_system` | bool, default false | system-seeded; deactivate-only, never hard-delete |
| timestamps | | |

Indexes: `(type, is_active, order_index)`, `parent_id`.

**Why `parent_id` with depth cap?** Accountants think hierarchically (Income > Donations > Corporate). Two extra columns now unlock tree-grouped reports later without a migration. UI caps depth at 1 to keep the picker simple; reports group by parent or by leaf depending on view.

### `accounting_transactions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `type` | enum('income','expense') | mirror of category type; denormalised for index speed |
| `category_id` | fk → `accounting_categories.id`, restrict on delete | |
| `amount_npr` | decimal(12,2) | always positive; sign is implied by `type` |
| `occurred_on` | date | the date the money moved (not when entered) |
| `reference_no` | string(50), nullable | optional bill / receipt / invoice number |
| `payee_or_payer` | string(150), nullable | counter-party (e.g. "Hari Bahadur", "NEA") |
| `payment_method_id` | nullable fk → `payment_methods.id`, set null on delete | reuses existing `PaymentMethod` table |
| `description` | text, nullable | free-form note |
| `description_ne` | text, nullable | bilingual note |
| `receipt_file_id` | nullable fk → `files.id`, set null on delete | private file, served via `files.private` signed route |
| `source` | enum('manual','membership_payment'), default 'manual' | |
| `source_payment_id` | nullable fk → `payments.id`, cascade on delete | set when `source = membership_payment` |
| `recorded_by_admin_user_id` | nullable fk → `admin_users.id`, set null on delete | who entered it |
| `voided_at` | nullable timestamp | soft-void; hard-delete blocked |
| `void_reason` | string(255), nullable | required when voiding |
| timestamps | | |

Indexes: `(type, occurred_on)`, `(category_id, occurred_on)`, `(source, source_payment_id)` **unique partial** (a `Payment` can mirror only once), `voided_at`, `occurred_on`.

### Settings (no new table — uses existing `app_settings` key/value)

| Key | Default | Notes |
|---|---|---|
| `accounting.fiscal_year_start_month` | `7` | 7 = Shrawan (mid-July). 1–12. |
| `accounting.include_membership_income` | `true` | master toggle for the mirror |
| `accounting.dashboard_chart_months` | `12` | rolling window on dashboard chart |
| `accounting.default_payee_required` | `false` | tighten validation later if needed |

Read via `Settings::get(...)`; write via `AppSetting::query()->updateOrCreate(['key' => ...], ['value_string' => ...])` + `Settings::flushCache()` per `reference_settings_api.md`.

### Module-to-private-file integration

Per `reference_private_file_authorization.md`, the `files.private` controller dispatches on path prefix. We add a new collection: `accounting/receipts/`. Authorization branch:

- Path prefix matches `accounting/receipts/{id}`
- File loaded; resolved via `AccountingTransaction::where('receipt_file_id', $id)->first()`
- Allow if **(a)** caller is `admin` guard AND has `accounting.view` permission, OR **(b)** caller is the `recorded_by_admin_user_id` admin
- Otherwise 403

## Membership payment auto-mirror

Goal: a single source of financial truth for staff, without duplicating data or breaking the membership flow.

**Mechanics**

1. Introduce two events: `App\Events\PaymentSucceeded(Payment $payment)`, `App\Events\PaymentReversed(Payment $payment)`. Both fired from `InvoiceService::markAsPaid()` and the equivalent reversal path (currently inline — extract minimally).
2. New listener `App\Listeners\Accounting\MirrorMembershipPaymentListener`:
   - If module not installed for tenant → return (no-op).
   - If `accounting.include_membership_income = false` → return.
   - Resolve `category_id` = system "Membership Income" category (created by `AccountingSystemCategoriesSeeder`; fail gracefully if missing, log warning).
   - `MirrorMembershipPaymentService::mirror($payment)` — creates `AccountingTransaction` with:
     - `source = membership_payment`, `source_payment_id = $payment->id`
     - `type = 'income'`, `amount_npr = $payment->amount_npr`
     - `occurred_on = $payment->reviewed_at?->toDateString() ?? $payment->submitted_at->toDateString()`
     - `description_en = "Membership payment #{$payment->id}"` (auto)
     - Unique partial index on `(source, source_payment_id)` guarantees idempotency.
3. On `PaymentReversed`: same service voids the mirror transaction with `void_reason = "Source payment reversed"`.

**UI treatment**

Mirror rows render with a "From membership" badge, are sorted into the normal transactions list, are **read-only** (edit / void / delete buttons hidden — they would silently no-op even if invoked), and the link target opens the source `Payment` admin page.

**Backfill**

`php artisan accounting:backfill-membership-income {--tenant= : tenant slug or "all"} {--dry-run}`

- Iterates `Payment::where('status', 'succeeded')->whereDoesntHave('accountingMirror')`
- Calls `MirrorMembershipPaymentService::mirror()` per row
- Idempotent across reruns (the unique index is the safety net)
- Dry-run reports counts without writing

**Disabling the mirror later**

Toggling `accounting.include_membership_income = false` stops new mirrors. Existing mirror rows stay but their visibility is filterable in the transactions list ("Hide membership mirrors" toggle). This avoids surprise data loss.

## UI structure

**Routes under `/admin/accounting/`** (all gated by `middleware('module:accounting')`):

| Path | Livewire component | Permission | Purpose |
|---|---|---|---|
| `/` | `Accounting\Dashboard` | `accounting.view` | KPIs + 2 charts |
| `/transactions` | `Accounting\TransactionTable` | `accounting.view` | list + filter + export |
| `/transactions/create` | `Accounting\TransactionForm` (modal) | `accounting.create` | create |
| `/transactions/{id}/edit` | `Accounting\TransactionForm` | `accounting.update` | edit manual rows only |
| `/categories` | `Accounting\CategoryManager` | `accounting.manage_categories` | CRUD + reorder |
| `/reports` | `Accounting\ReportPage` | `accounting.view_reports` | period summary + drilldown |
| `/settings` | `Accounting\Settings` | `accounting.manage_categories` | fiscal year, mirror toggle |

**Sidebar group** (in `resources/views/layouts/dashboard.blade.php`):

```
Accounting   (icon: calculator, color: emerald)
  ├ Dashboard
  ├ Transactions
  ├ Categories
  ├ Reports
  └ Settings
```

Conditional render: `if ($modules['accounting'] ?? false)`. Each item further gated by its own permission.

**Components**

All Livewire components in `app/Livewire/Admin/Accounting/`:
- `Dashboard.php` — assembles KPI metrics + two chart datasets
- `TransactionTable.php` — uses `WithPagination` + `InteractsWithToasts`
- `TransactionForm.php` — modal; tabs for income vs expense; category picker filters by type; receipt-upload via existing private-file upload pattern
- `CategoryManager.php` — single page with reorder; type tabs; parent picker; color picker
- `ReportPage.php` — filters mirror `FinancialReport`'s style; renders category breakdown table + month-by-month grid
- `Settings.php` — form

**Services** (`app/Services/Accounting/`):
- `TransactionService.php` — `create`, `update`, `void` (permission + validation + invariants)
- `MirrorMembershipPaymentService.php` — `mirror($payment)`, `void($payment)`
- `AccountingReportQuery.php` — parallels existing `FinancialReportQuery`; methods: `metrics($filters)`, `byCategory($filters)`, `byMonth($filters)`, `transactions($filters)`
- `CategoryService.php` — create/update/reorder with system-row protection

**Reuse** of existing concerns: `GeneratesUniqueSlugs`, `InteractsWithToasts`, `WithPagination`, `PermissionHelper::adminCan`, `Settings`, `AppSetting`, `PaymentMethod`, `File`, signed-URL private file route.

## Charts library — ApexCharts

**Choice:** ApexCharts (MIT, vanilla JS, ~120 KB gzipped) — first JS chart library in the codebase. Today the only chart is a hand-rolled SVG line on the dashboard (`resources/views/admin/dashboard.blade.php` lines 78-97).

**Why ApexCharts vs Chart.js:**
- Better responsive defaults out of the box
- Built-in toolbar (zoom, pan, download PNG / CSV) — useful for finance reports
- First-class donut + stacked bar without plugins
- Better look on tooltips and legends without theme work
- Cleanly destroyable + re-renderable inside Livewire's morphdom

**Integration**
- npm install `apexcharts` and `vue3-apexcharts` (not Vue — just leverages the lifecycle helper) → **just `apexcharts`** (vanilla); no Vue dep.
- Vite chunk split: `resources/js/accounting-charts.js` loaded only on accounting pages.
- Two Blade components:
  - `<x-chart.line :id="'income-trend'" :data="$lineData" :height="280" />`
  - `<x-chart.donut :id="'category-breakdown'" :data="$donutData" :height="280" />`
- Livewire hook: `wire:ignore.self` + Alpine `x-init` to mount; `Livewire.on('chart-updated', ...)` to swap data on filter changes.

## Seeded system categories

`AccountingSystemCategoriesSeeder` (idempotent, run on module install):

**Income (`is_system = true`)**
1. Membership Income (mirror target — referenced by `MirrorMembershipPaymentListener`)
2. Donations
3. Grants
4. Sponsorships
5. Service Revenue
6. Interest Income
7. Other Income

**Expense (`is_system = true`)**
1. Salaries & Wages
2. Rent
3. Utilities
4. Office Supplies
5. Travel & Transport
6. Events
7. Marketing
8. Professional Fees
9. Bank Charges
10. Other Expenses

All ship with Nepali translations. System categories cannot be hard-deleted; admins may deactivate them (hidden from pickers, existing transactions keep referencing). The slug `membership-income` is reserved.

## Permissions

| Permission | Display | Group |
|---|---|---|
| `accounting.view` | View accounting transactions and dashboard | accounting |
| `accounting.create` | Create transactions | accounting |
| `accounting.update` | Edit manual transactions | accounting |
| `accounting.delete` | Void transactions | accounting |
| `accounting.view_reports` | View reports and exports | accounting |
| `accounting.manage_categories` | Manage categories and settings | accounting |
| `accounting.export` | Download CSV / XLSX | accounting |

Seeded idempotently by `AccountingPermissionsSeeder`. Attached to `superadmin` role on install.

## Bilingual

All UI strings via `__('accounting.…')`. Two new language files:
- `lang/en/accounting.php`
- `lang/ne/accounting.php`

Per the i18n convention, every literal string in blade and Livewire renders through `__()`.

## Tests (TDD — write before implementation)

**Feature**
- `tests/Feature/Modules/AccountingModuleGatingTest.php` — 404 when uninstalled, 403 when permission missing
- `tests/Feature/Livewire/Admin/Accounting/TransactionFormTest.php` — create / update / void happy paths; validation; receipt upload
- `tests/Feature/Livewire/Admin/Accounting/CategoryManagerTest.php` — CRUD; system row protection; reorder
- `tests/Feature/Listeners/MirrorMembershipPaymentListenerTest.php` — mirrors on `PaymentSucceeded`; voids on `PaymentReversed`; honours include-membership setting; honours module-not-installed
- `tests/Feature/Console/AccountingBackfillCommandTest.php` — backfill idempotent; dry-run; per-tenant scoping
- `tests/Feature/Storage/AccountingReceiptAccessTest.php` — signed URL grants only with `accounting.view`
- `tests/Feature/Livewire/Admin/Accounting/DashboardTest.php` — KPIs + chart data shape
- `tests/Feature/Livewire/Admin/Accounting/ReportPageTest.php` — filter math; CSV / XLSX export shape

**Unit**
- `tests/Unit/Services/Accounting/AccountingReportQueryTest.php` — `metrics`, `byCategory`, `byMonth` math
- `tests/Unit/Services/Accounting/TransactionServiceTest.php` — create / update / void invariants; can't edit mirrored rows
- `tests/Unit/Services/Accounting/MirrorMembershipPaymentServiceTest.php` — idempotency via unique index; reversal flow
- `tests/Unit/Models/AccountingCategoryTest.php` — scopes; type/parent invariants
- `tests/Unit/Models/AccountingTransactionTest.php` — relationships; `voided_at` scope

Test base: `Tests\TestCase` with `Tests\Concerns\RefreshTwoDatabases` (central + tenant).

## Migration / deploy plan

1. Three tenant migrations (`accounting_categories`, `accounting_transactions`, plus `app_settings` keys — no migration; just seeder).
2. `AccountingPermissionsSeeder` — idempotent; attaches to superadmin.
3. `AccountingSystemCategoriesSeeder` — idempotent; seeds 7 income + 10 expense categories with EN/NE.
4. `php artisan modules:install accounting <tenant>` — uses existing `ModuleStateService::setInstalled`.
5. `php artisan accounting:backfill-membership-income --tenant=<tenant>` — one-shot per tenant after install.
6. `php artisan apis:sync` — no new APIs in v1, but run for safety.

**Rollback**: module uninstall hides the sidebar group and 404s the routes; transactions remain in the tenant DB (no destructive drop).

## Out-of-codebase considerations

- **Frontend chart asset size** — ApexCharts adds ~120 KB gzipped. Vite chunk split limits cost to accounting pages only.
- **Per-tenant view cache** — none specific; standard tenant cache scoping per `TenantCache` helper.
- **Production deploy** — production runner is auto-triggered on `production` branch push; main → production sync via CLI ff-only after merge (per `feedback_production_main_sync.md`).
- **Theme** — held until user direction. Module ships theme-token compliant (`bg-brand-primary`, `text-text`, etc.) per `feedback_tenant_admin_design_tokens.md`. Concrete look-and-feel pending user input.

## Open items (await user input)

- **Theme & visual tone** — colour palette beyond `emerald` accent; card density; chart styling
- **Default landing page** — dashboard or transactions list as the module's default route
- **Receipt requirement** — make `receipt_file_id` required on expense > X NPR?
- **Editable mirror rows** — should staff be able to *annotate* (add a description / category override) without breaking the source link? v1 = no, but worth confirming
- **Public-website surface** — does the tenant's public org page want a "Last year's income summary"?
