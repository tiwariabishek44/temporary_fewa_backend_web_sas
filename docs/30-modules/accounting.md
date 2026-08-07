# Accounting Module

**Status:** Design phase — no code yet. Awaiting user theme / UI direction.

**Key:** `accounting` · **Category:** Finance · **Plan capability:** `finance` · **Sectors:** all (`*`) · **Default install:** off

## Mental model

A cashbook ledger for tenant admins. Two tables, one app-settings group, two events, one auto-mirror listener, six Livewire admin pages. Membership payments flow in as read-only income; everything else is manually recorded.

Not a general ledger, not double-entry. The schema is shaped so a future GL upgrade is additive (new `account_id` column on transactions, new accounts table) rather than a rewrite — but that future work is explicitly out of scope for v1.

## Two surfaces

| Surface | Audience | Tech |
|---|---|---|
| `/admin/accounting/*` | Org admins (treasurer, secretary) | Livewire 3 + Tailwind 4 + ApexCharts |
| `(none in v1)` | Mobile / public users | n/a — admin-only for v1 |

## Tables (tenant DB)

- `accounting_categories` — bilingual, type-scoped (income vs expense), one level of nesting (`parent_id`), system rows protected
- `accounting_transactions` — typed entries, soft-void only, optional private-file receipt, optional link to source `Payment`

Settings live in `app_settings`:

- `accounting.fiscal_year_start_month` (default `7` = Shrawan)
- `accounting.include_membership_income` (default `true`)
- `accounting.dashboard_chart_months` (default `12`)

## Key invariants

1. **Mirror rows are immutable** — `source = 'membership_payment'` rows cannot be edited or hard-voided; they follow the source `Payment`'s state
2. **Idempotent mirroring** — unique partial index on `(source, source_payment_id)` is the safety net; the listener is queued and may retry
3. **System categories cannot be hard-deleted** — only deactivated
4. **NPR-only** — matches platform rule
5. **All amounts positive** — sign is implied by `type`
6. **Soft-void only** — `voided_at` + `void_reason` instead of `delete()`

## Events

- `App\Events\PaymentSucceeded(Payment $payment)` — fired by `InvoiceService::markAsPaid()` when status flips to `succeeded`
- `App\Events\PaymentReversed(Payment $payment)` — fired on the reversal path

These two events are new public extension points: any future module wanting to react to settled payments (e.g. fundraiser pledges) can subscribe.

## Listener

`App\Listeners\Accounting\MirrorMembershipPaymentListener` — queued. Mirrors `PaymentSucceeded` into an income transaction; voids on `PaymentReversed`. Honours module-install state and the `include_membership_income` setting; no-ops cleanly if either is off.

## Backfill

`php artisan accounting:backfill-membership-income {--tenant=} {--dry-run}` — idempotent retroactive mirror for tenants installing the module after going live.

## Permissions (7)

- `accounting.view`
- `accounting.create`
- `accounting.update`
- `accounting.delete`
- `accounting.view_reports`
- `accounting.manage_categories`
- `accounting.export`

## Files (private)

Receipts stored under `accounting/receipts/{transaction_id}/*`, served through the existing `files.private` signed-URL controller. Authorisation branch added per `reference_private_file_authorization.md`.

## Charts

ApexCharts (vanilla, MIT, ~120 KB gzipped). First JS chart library in the codebase. Chunked to load only on accounting pages via Vite. Two reusable Blade components: `<x-chart.line>`, `<x-chart.donut>`.

## Links

- Design spec: `docs/superpowers/specs/2026-05-26-accounting-module-design.md`
- UI wireframes (all 6 pages, ASCII): `docs/superpowers/specs/2026-05-26-accounting-ui-wireframes.md`
- User journeys (8 flows + anti-journeys): `docs/superpowers/specs/2026-05-26-accounting-user-journeys.md`
- Architecture decision records (13 ADRs): `docs/superpowers/specs/2026-05-26-accounting-adrs.md`
- Implementation plan: `docs/superpowers/plans/2026-05-26-accounting-module.md`
- Module registry reference: `docs/30-modules/module-registry.md`
- Sibling Finance module (template): the existing `loans` module — see `config/modules.php`, `database/seeders/LoanPermissionsSeeder.php`, `app/Livewire/Admin/Loans/`

## v2 candidates (not in scope today)

- Double-entry GL + chart of accounts
- P&L, balance sheet, trial balance statements
- Recurring transactions
- Bank reconciliation
- Period close / fiscal-year lock
- Mobile API surface (`/api/v1/accounting/*`)
- Public-page "Year in numbers" widget
- VAT / tax reporting
- Multi-currency
