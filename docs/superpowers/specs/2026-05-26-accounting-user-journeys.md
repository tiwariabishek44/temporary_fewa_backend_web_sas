# Accounting Module — User Journeys

**Date:** 2026-05-26
**Status:** Draft for review.
**Companion docs:** [`2026-05-26-accounting-module-design.md`](2026-05-26-accounting-module-design.md), [`2026-05-26-accounting-ui-wireframes.md`](2026-05-26-accounting-ui-wireframes.md)

These journeys anchor design decisions in real workflows. Every wireframe choice and permission split should serve at least one of these. If a flow below feels clunky, the design needs a rethink before code.

---

## Personas

| Persona | Role | Daily activity | Permissions |
|---|---|---|---|
| **Treasurer Tara** | Tenant treasurer | Records donations, pays bills, runs monthly reports | `accounting.*` (all 7) |
| **Secretary Sita** | Tenant secretary | Occasionally records expenses, mostly views | `accounting.view`, `.create`, `.view_reports` |
| **President Prem** | Tenant board head | Reads reports during board meetings | `accounting.view`, `.view_reports`, `.export` |
| **Superadmin** | Platform operator | Installs the module on tenants, runs backfills | central — module install/uninstall |

The 7-permission split exists to let Sita help with data entry without exposing settings or category management.

---

## Journey 1 — New tenant onboarding (one-time)

**Actor:** Superadmin (platform) + Treasurer Tara (tenant)

**Trigger:** Tenant signs up for a Finance-tier plan and wants accounting.

**Steps**

1. Superadmin opens the tenant page in the central panel, toggles "Accounting" on under Modules → confirms.
2. Background: `ModuleStateService::setInstalled('accounting', $tenant, true)` runs migrations (idempotent), seeds `AccountingPermissionsSeeder` + `AccountingSystemCategoriesSeeder`, fires module-installed event.
3. (Optional) Superadmin runs `php artisan accounting:backfill-membership-income --tenant=acme` to backfill historical income (one CLI call).
4. Tara logs in. The sidebar now shows a new **Accounting** group. She clicks it and lands on the dashboard.
5. Dashboard renders: KPIs already populated (backfill ran), charts already populated, "First, customize your categories?" hint banner.
6. Tara clicks Settings → confirms fiscal-year start (defaults to Shrawan, but she changes to Falgun because her org follows a different cycle) → toggles the receipt threshold to `5000` NPR → saves.
7. Tara clicks Categories → renames "Service Revenue" → "Training Fees" → adds two children under "Donations" ("Individual", "Corporate") → reorders → done.
8. Done. Module is alive.

**Time budget:** under 5 minutes if backfill ran.

**Failure modes**
- Backfill not run → KPIs show only manual entries; "Re-run backfill" button on Settings is the recovery path.
- Tara has no `accounting.manage_categories` permission → Settings/Categories sidebar items hidden; the dashboard works fine.

---

## Journey 2 — Treasurer's monthly close (recurring)

**Actor:** Treasurer Tara
**Trigger:** End of Nepali month or fiscal month.
**Frequency:** ~monthly.

**Steps**

1. Tara navigates to `/admin/accounting/transactions` with **This month** preselected.
2. She skims the list. Sees one mirrored row marked `ⓜ` she doesn't recognise → clicks the row menu → "View source payment" → confirms it's legitimate → back.
3. She sorts by date descending, scans for misses → adds two cash donations from last week using **+ Record income** → attaches scanned receipt photos.
4. She filters to **Expense only** for the month → confirms the rent and utility entries are present → records two missing entries.
5. She navigates to **Reports**, period preset = **This month**.
6. Glances at the summary: Income / Expense / Net. Looks reasonable.
7. By-category breakdown: clicks "Donations" → drilldown opens the transactions list filtered to Donations + this month — for board pre-read.
8. Back to Reports → **Export ▼** → **XLSX** → file downloads with all current filters applied.
9. Emails the XLSX to President Prem before the board meeting.

**Time budget:** 15-20 minutes including data-entry catch-up.

**Design implications**
- Mirror rows must be clearly distinguishable but **inline** in the list — separating them into a tab would force Tara to bounce. ✅ wireframe matches.
- Drilldown from category to filtered list is critical. ✅ wireframe matches.
- Export must carry the active filters. ✅ wireframe matches.

---

## Journey 3 — Recording an expense with a receipt (most common single action)

**Actor:** Secretary Sita
**Trigger:** A vendor invoice lands in her inbox.

**Steps**

1. Sita is on any accounting page. Hits **+ Record expense** (bottom of dashboard or transactions page).
2. Slide-over opens. Type defaults to "Expense" (matching the button).
3. Date → today (default). Tabs to Category → opens combobox → types "rent" → picks "Rent" (system category).
4. Amount → types `22000`. (Form auto-formats to `22,000.00` on blur.)
5. Payer name → "Sushil Land Holdings" (drag-down autocomplete suggests from history; first time = no suggestion).
6. Reference no → invoice number.
7. Payment method → "Bank transfer".
8. Receipt → drags the PDF from inbox into the dropzone → upload progresses → green check.
9. Hits **Save entry** → slide-over closes → toast: "Expense recorded · NPR 22,000 to Rent" → the new row sits at the top of the list with a brief highlight animation.

**Time budget:** 30-45 seconds (the receipt drag is the slowest step).

**Design implications**
- Slide-over (not centered modal) keeps the underlying list visible, supporting "did I already record this?" double-checking. ✅
- Payee/payer autocomplete from history (using `LIKE` against last 90 days of distinct values) would be a v1.1 quality bump — flagged for later.
- Receipt is uploaded via Livewire's `WithFileUploads` to the existing private-files pipeline. The receipt URL becomes signed at view time.

**Failure modes**
- File too big → Livewire validation error inline, file stays in dropzone for re-attempt.
- Network drop mid-upload → Livewire shows transient error, file re-uploads on retry.
- Required category missing → save button disabled until selected (no error message needed).
- Sita lacks `accounting.create` → CTAs hidden; sidebar item still works for view-only.

---

## Journey 4 — Auto-mirror happens (passive — no action by treasurer)

**Actor:** System (listener) + Treasurer Tara (observer)
**Trigger:** Member completes a payment; admin marks invoice paid.

**Steps**

1. A member submits a payment slip for invoice INV-2026-04823. (`Payment` row created with status `pending_review`.)
2. Admin reviews the slip in `/admin/payments` → "Approve" → `Payment.status = succeeded`. `InvoiceService::markAsPaid` fires `event(new PaymentSucceeded($payment))`.
3. `MirrorMembershipPaymentListener` (queued) wakes up:
   - Checks `Settings::isModuleEnabled('accounting')` → true
   - Checks `accounting.include_membership_income` → true
   - Resolves system "Membership Income" category id (cached)
   - Calls `MirrorMembershipPaymentService::mirror($payment)`
   - Service inserts `accounting_transactions` row with `source = membership_payment`, `source_payment_id = 4823`, `amount_npr = 1500`, `occurred_on = $payment->reviewed_at`
   - Unique partial index prevents double-write if the job retries
4. Within ~2 seconds (queue lag), Tara's dashboard auto-updates on her next page interaction: KPI "This month income" ticks up by 1500, the donut shifts, the recent-transactions strip shows the new mirrored row.
5. Tara never had to do anything.

**Edge: payment reversed**
1. Two days later, the admin reverses the payment (`Payment.status = reversed`). Event `PaymentReversed` fires.
2. Listener voids the mirror transaction with `void_reason = 'Source payment reversed'`.
3. Mirror row vanishes from KPI math but remains in the list (with a strike-through and "Voided · source reversed" tag) — Tara has an audit trail.

**Design implications**
- The mirror is **never** the source of truth; the `Payment` row is. The mirror is a derived projection. This is why mirrored rows are read-only.
- Toggling the master setting `accounting.include_membership_income` off does not delete existing mirrors — it only stops new ones. This avoids surprise data loss; the existing-mirror visibility toggle in the list ("Include mirrored ✓") is the disclosure switch.

---

## Journey 5 — Fiscal-year close (annual)

**Actor:** Treasurer Tara → President Prem
**Trigger:** End of fiscal year (Ashadh in default config).

**Steps**

1. Tara goes to Reports → switches period to **Fiscal year** → confirms the current FY range (auto-computed from `accounting.fiscal_year_start_month`).
2. The page now shows the full-year summary, the by-category breakdown, and the month-by-month grid (12 rows).
3. She exports **XLSX** twice: once with `Include mirrored = on` (the comprehensive ledger), once with mirrored off (the manual-only ledger).
4. She switches period to last FY using the small year selector (back-arrow) → confirms last year's totals haven't drifted (they shouldn't, mirror voids are explicit).
5. Hands both XLSX files to the accountant for external audit + statutory filing.

**Time budget:** 5 minutes (the export does the work).

**Design implications**
- Period selector must support year-over-year comparison. The wireframe's FY dropdown (top-right of Dashboard) handles this; Reports gets a similar control.
- "Include mirrored" filter is also surfaced in Reports, not just the transactions list, because both granularities matter at year-end.
- No period **lock** in v1 (an open question). If Tara accidentally adds a transaction dated last FY, it would silently change last year's numbers. v2 candidate: an `accounting.delete` (or new `accounting.amend_closed_period`) permission gates dated-before-cutoff edits.

---

## Journey 6 — Mid-cycle category rename without breaking history

**Actor:** Treasurer Tara
**Trigger:** Board renames "Membership Income" to "Annual Subscription Fees" in their internal vocabulary.

**Steps**

1. Tara goes to Categories → clicks "Membership Income" → inline editor opens.
2. She changes `name_en` to `Annual Subscription Fees` and `name_ne` to the Nepali equivalent.
3. Saves. Toast: "Category renamed".
4. Every existing transaction (mirrored and manual) continues to point at the same row (by id). Reports retroactively show the new label. The mirror listener continues to find this category (it resolves by `slug='membership-income'` and `is_system=true`, which are immutable).

**Design implications**
- **Slug is the stable handle** for system categories, not the display name. The mirror listener and the seeder both lookup by slug → safe to rename freely.
- Hard-delete is blocked for `is_system = true` rows; deactivate is allowed but should warn (existing transactions still reference it).

---

## Journey 7 — Read-only board member view

**Actor:** President Prem
**Trigger:** Board meeting, projector showing accounting screen.

**Steps**

1. Prem logs in with his admin user. His role grants only `accounting.view` + `accounting.view_reports` + `accounting.export`.
2. Sidebar shows Accounting → Dashboard, Transactions, Reports. **Categories and Settings are hidden.**
3. He opens Dashboard, glances at KPIs, then Reports → FY view.
4. He drills into "Donations" → views transaction list — read-only (no `+ Record` CTAs render because he lacks `.create`).
5. Exports XLSX for the meeting minutes.
6. He never sees a destructive action.

**Design implications**
- Every CTA and every row menu item is independently permission-gated. A user with `.view` but not `.update` sees no edit buttons; with `.view` but not `.delete` sees no void buttons.
- The wireframes assume rendering-time gating — buttons disappear, not just disable, because absent buttons signal "you can't" cleanly.

---

## Journey 8 — Module uninstall (rare)

**Actor:** Superadmin
**Trigger:** Tenant downgrades plan or no longer wants the module.

**Steps**

1. Superadmin toggles "Accounting" off in the central tenant page.
2. `ModuleStateService::setInstalled('accounting', $tenant, false)` runs.
3. Routes 404 immediately (sidebar group disappears for all tenant admins on next page load).
4. **Data is preserved.** Both tables remain in the tenant DB; reinstalling restores access without backfill needed.
5. Mirror listener detects module disabled and no-ops on new payments.

**Design implications**
- Uninstall is non-destructive by design. The only destructive path is a separate tenant-deletion flow (out of scope here).

---

## Anti-journeys (things the design must prevent)

| Anti-journey | Prevention |
|---|---|
| A user accidentally double-posts a mirrored payment | Unique partial index on `(source, source_payment_id)` |
| A user edits a mirrored row and corrupts membership accounting | Edit buttons hidden in UI; service layer rejects |
| A user voids a system category and breaks the mirror listener | Categories deactivate-only (system); listener gracefully no-ops if "Membership Income" not found, logs warning |
| A user runs the backfill twice and double-counts everything | Backfill is idempotent (uses the unique index as the safety net) |
| A user with `accounting.view` can read another tenant's receipts | Receipt files served via `files.private` route, scoped by tenant DB connection + signed URL |
| A user disables `include_membership_income` and existing mirrors disappear from KPI math but not the list | KPI excludes voided rows; list shows them with a "Hide mirrored" toggle — disclosure-first, no silent data loss |
| A treasurer changes fiscal-year start mid-year and the dashboard breaks | Dashboard FY computation re-runs on every render; old months remain in the data unchanged |

---

## Open journey questions (await user input)

1. Should board members get a **read-only public link** ("share this snapshot") for accountants without admin access? Likely v2.
2. Is there an **approval queue** flow expected for large expenses (e.g. > 50,000 NPR needs President sign-off before posting)? Currently out of scope.
3. Should the dashboard show **comparison vs budget**? Implies a budget table — out of scope for v1.
4. **Annual receipts** — a tenant signing up needs a one-click "issue donation receipt PDF" for each donor; that's the Certificates module's territory but may want an entry-point button from the Accounting transaction row.
