# Accounting Module — Architecture Decision Records

**Date:** 2026-05-26
**Status:** Draft. These ADRs capture the *why* behind the trickier design choices in [`2026-05-26-accounting-module-design.md`](2026-05-26-accounting-module-design.md). Each one summarises the alternatives considered and the trade-off accepted, so future contributors don't relitigate decisions that have already been made.

---

## ADR-001 — Cashbook over double-entry GL

**Decision:** Ship a single-entry cashbook (one row per transaction, sign implied by `type`). Do **not** ship a double-entry general ledger with chart of accounts, journals, debits/credits.

**Alternatives considered**
1. **Full double-entry** — every transaction creates two journal lines (debit + credit) summing to zero. Provides trial balance, P&L, balance sheet for free.
2. **Hybrid** — single-entry UX over a double-entry schema, so a future GL upgrade is non-destructive.
3. **Single-entry cashbook (chosen)** — one row per transaction.

**Why this choice**

- The target persona is a tenant treasurer, not an accountant. Double-entry mental model is a usability cliff: "why do I have to pick two accounts when I'm just recording a donation?"
- 90 % of the value (income / expense tracking, categorisation, reports, charts) comes from single-entry.
- The schema is **mostly forward-compatible** with future double-entry — the `category_id` foreign key can become `account_id` (with a `chart_of_accounts` table), and a new `journal_entries` table can post pairs while leaving these rows as a flat ledger projection. We have not painted ourselves into a corner.

**Consequences**

- We cannot ship a true P&L or balance sheet in v1 (reports are aggregates over the flat list, which is fine for the persona but not for an auditor).
- A future "Accounting Pro" tier could layer GL on top without invalidating tenant data.
- Lower implementation cost and lower test surface area for v1.

---

## ADR-002 — Auto-mirror membership Payments as income

**Decision:** When `Payment.status` transitions to `succeeded`, asynchronously create a read-only income transaction in the accounting ledger.

**Alternatives considered**
1. **Manual entry only** — accounting is fully decoupled. Treasurer enters every membership payment by hand or uses the existing Financial Report.
2. **On-read projection** — never store mirror rows; the accounting list `UNION`s real rows with a virtual derivation of `Payment` rows at query time.
3. **Eager mirror with listener (chosen)** — store mirror rows on the `PaymentSucceeded` event.

**Why this choice**

- Treasurers shouldn't have to consult two reports to answer "how much did we make this month?".
- Manual entry creates risk of double-counting (treasurer logs membership income the system already knows about) or under-counting (treasurer forgets).
- On-read projection is elegant but ruins index strategy — every aggregate query becomes a `UNION` over two tables with mismatched indexes; date-range filters become slow.
- Eager mirror with a queued listener + unique partial index gives O(1) writes, idempotent retries, and a clean uneditable UX badge.

**Consequences**

- Two events (`PaymentSucceeded`, `PaymentReversed`) become public extension points — future modules can subscribe (e.g. donor-thank-you mailer, audit log).
- A toggle (`accounting.include_membership_income`) is required to let a treasurer opt out without code surgery.
- The mirror rows are a denormalisation — the source `Payment` is the truth, the mirror is the projection. UI must reflect this clearly (read-only badge).

---

## ADR-003 — One-level category nesting (not flat, not unbounded tree)

**Decision:** Allow categories to have a `parent_id` for **one level** of nesting. UI caps depth at 1 in validation.

**Alternatives considered**
1. **Flat** — no parent. Simple, but cannot represent "Donations > Individual / Corporate" naturally.
2. **Unbounded tree** — full recursive hierarchy. Powerful, but introduces tree-walk queries, depth-rendering complexity, and an open invitation to organise into a maze.
3. **One level (chosen)** — parent or leaf, max depth 1.

**Why this choice**

- Real-world accountants and treasurers think in two tiers (`Income > Donations > Corporate Donations`). Three+ tiers exist in enterprise charts of accounts but not in NGO/cooperative cashbooks.
- Schema cost is identical to flat (one nullable FK + one index). Removing the limit later is a UI change, not a migration.
- Bounded depth keeps the category picker simple — no recursive tree component, no breadcrumb chasing.

**Consequences**

- Reports group by parent or leaf; the wireframe shows parent rolled up with children indented underneath.
- The seed data uses depth=0 only for system rows (no system children) so admins can opt into nesting without inheriting it.
- A future v2 widening to depth=2 is additive; existing data is unaffected.

---

## ADR-004 — Soft-void over hard-delete

**Decision:** Transactions cannot be hard-deleted. They are voided via `voided_at` timestamp + required `void_reason`.

**Alternatives considered**
1. **Hard delete with no audit trail.**
2. **Hard delete with separate audit-log table.**
3. **Soft delete via Laravel's `SoftDeletes` trait** (`deleted_at`).
4. **Soft-void with explicit columns (chosen)** — `voided_at`, `void_reason`.

**Why this choice**

- Accounting demands an audit trail. Hard delete is unacceptable for financial data.
- A separate audit-log table is overkill for v1; we already capture `recorded_by_admin_user_id` for who-entered-it.
- Laravel's `SoftDeletes` conflates "deleted" with "voided" — the latter requires a reason, scope filters that *include* voided rows in audit views, and explicit handling in aggregates.
- Explicit `voided_at` + `void_reason` columns make the model self-documenting and let reports cleanly filter `whereNull('voided_at')` for live data vs include voided for audit.

**Consequences**

- All aggregate queries must scope `whereNull('voided_at')`. Default scope on the model — opt out for audit views.
- Voiding a mirror is automatic on `PaymentReversed`. Voiding a manual entry needs explicit reason. UI surfaces this.
- A future v2 audit-log table can layer on top without changing this model.

---

## ADR-005 — ApexCharts over Chart.js, ECharts, or hand-rolled SVG

**Decision:** Introduce **ApexCharts** (MIT, ~120 KB gzipped, vanilla JS) as the first JS chart library. Load it only on accounting pages via a Vite chunk.

**Alternatives considered**
1. **Hand-rolled SVG** — same as the existing dashboard chart. Zero dep cost.
2. **Chart.js** — most popular, canvas-rendered, ~75 KB.
3. **ECharts** — feature-rich, ~400 KB.
4. **ApexCharts (chosen)** — SVG-rendered, MIT, ~120 KB.

**Why this choice**

| Criterion | Hand-rolled | Chart.js | ECharts | ApexCharts |
|---|---|---|---|---|
| Dev time for 2 chart types | high | low | low | low |
| Responsive defaults | manual | OK | great | great |
| Built-in toolbar (zoom/export) | none | needs plugin | yes | yes |
| Donut chart out of the box | manual | OK | great | great |
| Bundle size | 0 | 75 KB | 400 KB | 120 KB |
| Livewire morphdom safety | trivial | needs `wire:ignore` | needs `wire:ignore` | needs `wire:ignore.self` (handles cleanly) |
| Theming flexibility | total | OK | total | very good |
| Licence | n/a | MIT | Apache-2.0 | MIT |

ApexCharts wins on the responsive + toolbar + bundle-size triple. The 120 KB cost is acceptable when chunked away from the rest of the app.

**Consequences**

- Becomes the codebase standard for future charts (superadmin reports, public dashboards).
- Two reusable Blade components (`<x-chart.line>`, `<x-chart.donut>`) hide the integration details.
- Accessibility: charts must render a hidden `<table>` fallback for screen readers and the no-JS case (`feedback_vite_lazy_assets_brittle.md`).

---

## ADR-006 — Module routes are admin web only in v1 (no REST API)

**Decision:** The Accounting module exposes **only** Livewire admin web routes in v1. No `/api/v1/accounting/*`.

**Alternatives considered**
1. **Admin web + read-only API** for the mobile app (members see org finances).
2. **Admin web + full API.**
3. **Admin web only (chosen).**

**Why this choice**

- The mobile app's audience is members, not treasurers. Members don't need to see an income/expense ledger.
- Per `CLAUDE.md`: "No Admin REST API". Accounting is admin-only; mobile-facing surface needs a separate user story (e.g. "share annual report PDF") which is a different module concern.
- API surface is dead weight until there's a consumer; YAGNI.

**Consequences**

- No `ApiEndpointDescriptionsSeeder` updates required (lighter change set).
- A future v2 can layer a `/api/v1/accounting/reports/yearly-summary` route for the public-org-page surface without disturbing v1.

---

## ADR-007 — Reuse `PaymentMethod` instead of creating an `accounting_payment_methods` table

**Decision:** The `accounting_transactions.payment_method_id` foreign key points at the existing `payment_methods` table.

**Alternatives considered**
1. **New table** — fully isolated, `accounting_payment_methods`, no FK to existing system.
2. **String column** — store the method as a free-form string ("cash", "bank", "esewa").
3. **Reuse existing FK (chosen).**

**Why this choice**

- Tenants already configure payment methods for membership invoices (eSewa, manual slip, bank). Forcing them to redefine for accounting is redundant.
- The relationship is loose — accounting transactions don't go through the same gateway logic; they just reference *which channel* the money moved through, for reporting.
- Foreign-key constraint with `set null on delete` keeps the data clean if a method is removed (transaction retains the historical reference, just shows "Unknown" in the UI).

**Consequences**

- The `PaymentMethod` model gains a new inverse relationship (`accountingTransactions()`); cosmetic.
- If a tenant uses payment methods that aren't applicable to manual expense entries (e.g. "Online via eSewa" doesn't apply to "Rent paid in cash"), the picker should be unfiltered — admins pick what makes sense.

---

## ADR-008 — Receipts via existing `files.private` controller, not a new storage path

**Decision:** Transaction receipts are stored under `accounting/receipts/{transaction_id}/` and served through the existing `files.private` signed-URL route. Authorisation extends `PrivateFileController` with one new branch.

**Alternatives considered**
1. **Public storage** — simple, but receipts can contain PII / financial data; do not expose.
2. **New dedicated controller** — `AccountingReceiptController` with its own signed URL generation.
3. **Reuse existing private-files controller (chosen)** — add an authorisation branch.

**Why this choice**

- The platform already has a hardened private-file pipeline (`reference_private_file_authorization.md`). Reusing it inherits the security review.
- One controller, one signed-URL secret, one place to audit.
- Authorisation branch for accounting is clearly bounded ("admin guard + `accounting.view` permission, scoped by tenant").

**Consequences**

- `PrivateFileController` grows by ~10 lines.
- New collection prefix `accounting/receipts/` documented in `reference_private_file_authorization.md` updates.
- File hard-deletion follows the existing model — `File` model with `set null on delete` on `receipt_file_id`. Voiding a transaction does **not** delete the receipt (audit retention).

---

## ADR-009 — Settings live in existing `app_settings`, not a dedicated table

**Decision:** Accounting settings are key/value rows in the existing `app_settings` table under the `accounting.*` namespace.

**Alternatives considered**
1. **New `accounting_settings` table** — singleton row pattern, one column per setting.
2. **Hard-coded constants** — no per-tenant configurability.
3. **Reuse `app_settings` (chosen).**

**Why this choice**

- `app_settings` is the platform's existing key/value config bucket. Every other module-level config uses it (per `reference_settings_api.md`).
- Adds zero schema; reads are cached via `Settings::get()`; writes flush via `Settings::flushCache()`.
- New settings can be added at any time without migration.

**Consequences**

- Settings reads are cached — must call `Settings::flushCache()` after a write.
- Type coercion handled by the `value_string` column + casting at read time (helper methods can wrap).
- No model class needed for settings — just key constants in `App\Support\Accounting\Settings` if we want type-safe accessors.

---

## ADR-010 — Backfill is a one-shot artisan command, not part of the install seeder

**Decision:** Provide `php artisan accounting:backfill-membership-income {--tenant=} {--dry-run}` as a deliberate, opt-in command. Module install does **not** automatically backfill.

**Alternatives considered**
1. **Auto-backfill on install** — install runs the backfill as part of the seeder.
2. **No backfill** — only new payments flow in; historical income remains in the legacy report only.
3. **Manual artisan command (chosen).**

**Why this choice**

- Backfilling can take minutes on tenants with thousands of historical payments. Install should be fast and predictable.
- An ops engineer can run backfill against a single tenant or all tenants explicitly, with `--dry-run` to verify counts first.
- Idempotent (the unique partial index is the safety net) — re-running is harmless.

**Consequences**

- Install docs must mention the backfill step.
- The Settings page surfaces "Currently mirroring N payments — Re-run backfill" as a maintenance affordance.
- Future v2 could auto-schedule backfill via a queued job after install, but the manual command remains the canonical recovery path.

---

## ADR-011 — No period-close / fiscal-year lock in v1

**Decision:** Treasurers can create or void transactions dated in any prior period. There is no enforced "books closed for FY 2025/26" lock.

**Alternatives considered**
1. **Hard lock** — once a fiscal year passes, no edits allowed (transactions dated within rejected).
2. **Soft lock with override permission** — `accounting.amend_closed_period` permission lets specific admins bypass.
3. **No lock (chosen).**

**Why this choice**

- v1 is a cashbook for small org treasurers, not an audited GL. The persona's main pain is "I forgot to record last month's rent" — locks block legitimate catch-up.
- A lock requires policy ("what defines closed?", "who can unlock?") that nobody has asked for yet.
- The void mechanism already provides an audit trail for late corrections.

**Consequences**

- Reports for last FY can silently shift if late entries land. The XLSX export filename includes the export date so consumers can recognise stale snapshots.
- A future v2 lock can layer on with a new permission, leaving v1 data untouched.

---

## ADR-012 — Permissions are fine-grained (7) instead of coarse (2)

**Decision:** Define 7 permissions — `view`, `create`, `update`, `delete`, `view_reports`, `manage_categories`, `export`.

**Alternatives considered**
1. **Coarse: `accounting.read`, `accounting.write`.**
2. **Mid: 4 perms (`view`, `manage_transactions`, `manage_categories`, `view_reports`).**
3. **Fine: 7 perms (chosen).**

**Why this choice**

- The persona matrix (treasurer / secretary / president) shows three real, distinct profiles. Fine-grained perms map cleanly onto them.
- Secretary needs `view` + `create` without `delete` or `manage_categories`. Coarse perms can't express this.
- President needs `view_reports` + `export` without `create`. Coarse perms can't express this either.
- Existing modules (e.g. loans with 6 permissions) set the precedent — 7 is consistent with the codebase.

**Consequences**

- Default `superadmin` role gets all 7. Other roles assemble subsets via the existing role builder.
- Sidebar rendering and CTA visibility both check the relevant individual permission — never the bundle.
- Migration cost: a single seeder run. Documentation cost: one permission matrix in the README.

---

## ADR-013 — System categories cannot be deleted (only deactivated), and have stable slugs

**Decision:** Categories with `is_system = true` cannot be hard-deleted. Their `slug` is treated as an immutable identifier; UI prevents slug edits on system rows.

**Alternatives considered**
1. **Allow delete of system rows** — admin freedom.
2. **Disallow delete + allow rename including slug** — admin can break the listener.
3. **Disallow delete, allow display rename, lock slug (chosen).**

**Why this choice**

- The mirror listener resolves "Membership Income" by slug, not by display name. Renaming the display ("Annual Subscription Fees") must work; renaming the slug must not.
- Deleting "Membership Income" would orphan thousands of existing transactions and break the listener silently.
- System rows are infrastructure; their identity must be stable.

**Consequences**

- The category form locks the slug field for system rows (read-only, with a tooltip explaining why).
- The seeder is idempotent on slug, so re-running it after a display rename is safe.
- Deactivating a system row hides it from pickers but leaves existing transactions intact and the listener intact (the lookup still finds it because the listener doesn't filter on `is_active`).

---

## Open ADRs (to be written once user direction lands)

- **ADR-014** — Theme tokens vs custom palette for accounting cards and charts
- **ADR-015** — Default landing route (Dashboard vs Transactions)
- **ADR-016** — Receipt-required threshold default and override pattern
- **ADR-017** — Public-website surface for tenants (financial transparency widget)
- **ADR-018** — Approval workflow for high-value expenses (if scope expands)
