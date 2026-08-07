# Accounting Module — UI Wireframes (ASCII)

**Date:** 2026-05-26
**Status:** Draft wireframes for theme/UI conversation. Layouts are decoupled from final styling — they describe **structure and information density**, not pixels.
**Companion docs:** [`2026-05-26-accounting-module-design.md`](2026-05-26-accounting-module-design.md), [`2026-05-26-accounting-user-journeys.md`](2026-05-26-accounting-user-journeys.md)

## Conventions used in these wireframes

```
┌─ ─┐  page / section frame
[xxxx]  button (primary action)
(xxxx)  button (secondary / ghost)
<xxxx>  link
{xxxx}  input field / dropdown
[ ✓ ] toggle
●       active state
○       inactive state
─       divider
…       truncated content
```

Mobile layout is **out of scope for v1** (admin-only desktop). All widths assume the existing admin layout sidebar at 250 px and a main content area filling the rest.

---

## 1. Dashboard — `/admin/accounting/`

The treasurer's home page. One screen, no scrolling on a typical laptop, answers "how are we doing this month and this year?"

```
┌────────────────────────────────────────────────────────────────────────────┐
│  Accounting                                              FY 2026/27 ▼      │
│  Cashbook · Last updated 2 min ago                                         │
├────────────────────────────────────────────────────────────────────────────┤
│                                                                            │
│  ┌────────────────┐  ┌────────────────┐  ┌────────────────┐  ┌──────────┐  │
│  │ This month     │  │ This month     │  │ Net this month │  │ FY total │  │
│  │ Income         │  │ Expense        │  │                │  │ Income   │  │
│  │                │  │                │  │                │  │          │  │
│  │ NPR 142,500    │  │ NPR  68,200    │  │ NPR +74,300    │  │ 1.42 Cr  │  │
│  │ ↑ 18% vs prev  │  │ ↑  4% vs prev  │  │ ↑ 28% vs prev  │  │ 412 txns │  │
│  └────────────────┘  └────────────────┘  └────────────────┘  └──────────┘  │
│                                                                            │
│  ┌─────────────────────────────────────┐  ┌─────────────────────────────┐  │
│  │ Income vs Expense — last 12 months  │  │ This month by category      │  │
│  │                                     │  │                             │  │
│  │     ▁▂▃▅▆▅▄▃▅▆▇█  income            │  │      ┌─ Donations 38%       │  │
│  │     ▁▁▂▂▃▃▂▃▃▃▄▄  expense           │  │   ╭──╮  Membership 31%      │  │
│  │                                     │  │   │  │  Service rev. 18%    │  │
│  │  J A S O N D J F M A M J            │  │   ╰──╯  Sponsorships 9%     │  │
│  │                                     │  │      └─ Other 4%            │  │
│  └─────────────────────────────────────┘  └─────────────────────────────┘  │
│                                                                            │
│  Recent transactions                                  <View all → >         │
│  ┌────────────────────────────────────────────────────────────────────────┐│
│  │ 2026-05-25  Donation     Hari Bahadur Shrestha     +5,000   Donations  ││
│  │ 2026-05-24  Membership   (mirror — Payment #4821)  +1,500   Memb. Inc. ││
│  │ 2026-05-24  Rent         Office landlord           -22,000  Rent       ││
│  │ 2026-05-23  Membership   (mirror — Payment #4820)  +1,500   Memb. Inc. ││
│  │ 2026-05-22  Utility      NEA                       -3,400   Utilities  ││
│  └────────────────────────────────────────────────────────────────────────┘│
│                                                                            │
│  [+ Record income]   [+ Record expense]                                    │
└────────────────────────────────────────────────────────────────────────────┘
```

**Notes**

- **FY selector** top-right (defaults to current). Lets treasurer review last year without leaving the page.
- **4 KPI cards** in one row. Comparison arrow against the previous comparable period (month-on-month, year-on-year for FY card).
- **2 charts side-by-side.** Line chart on the left fills 2/3 width, donut on the right 1/3. The line shows two series; the donut shows current-month income breakdown only (treasurers care more about where money came from than expense breakdown).
- **5 most recent transactions** as a quick-glance strip. Each row is a link to the transaction detail. Mirror rows annotated with a `(mirror — Payment #N)` parenthetical.
- **Two big CTAs** at the bottom — record income / expense — short-circuit the most common action.

**Empty state** (zero transactions ever): KPI cards show `NPR 0` with a "First, record an entry" inline hint; the chart area collapses to a single illustrated empty panel; the two CTAs grow to fill the space.

---

## 2. Transactions list — `/admin/accounting/transactions`

The workhorse page. Where treasurers spend most of their time.

```
┌────────────────────────────────────────────────────────────────────────────┐
│  Transactions                                                              │
├────────────────────────────────────────────────────────────────────────────┤
│  Filters                                                                   │
│  ┌──────────────────────────────────────────────────────────────────────┐  │
│  │ Type: ● All  ○ Income  ○ Expense                                     │  │
│  │ Category: {Any           ▼}   Date: {This month ▼}  {From} → {To}    │  │
│  │ Method: {Any ▼}   Source: {Any ▼}  [ ✓ ] Include mirrored            │  │
│  │ Search: {free text                                          🔍}      │  │
│  │                                          (Clear filters)  (Export ▼) │  │
│  └──────────────────────────────────────────────────────────────────────┘  │
│                                                                            │
│  Showing 1 – 25 of 412 · Filtered total: NPR +218,400 (in: 312k, out: 94k) │
│                                                                            │
│  ┌──────────────────────────────────────────────────────────────────────┐  │
│  │ Date       Type   Category      Payee/Payer   Amount     Method  ⋮  │  │
│  │──────────────────────────────────────────────────────────────────── │  │
│  │ 2026-05-25 IN     Donations     Hari B.       +5,000     Cash    ⋮  │  │
│  │ 2026-05-24 IN ⓜ   Memb. Income  —             +1,500     Slip    ⋮  │  │
│  │ 2026-05-24 OUT    Rent          Landlord      -22,000    Bank    ⋮  │  │
│  │ 2026-05-23 IN ⓜ   Memb. Income  —             +1,500     Slip    ⋮  │  │
│  │ 2026-05-22 OUT    Utilities     NEA           -3,400     Bank    ⋮  │  │
│  │ 2026-05-22 IN     Sponsorships  Acme Co       +25,000    Cheque  ⋮  │  │
│  │ …                                                                   │  │
│  └──────────────────────────────────────────────────────────────────────┘  │
│                                                                            │
│         ‹ Prev  1  2  3  4  …  17  Next ›                                  │
│                                                                            │
│  [+ Record income]   [+ Record expense]                                    │
└────────────────────────────────────────────────────────────────────────────┘
```

**Row legend**
- `IN` / `OUT` colour-coded chips (income = positive; expense = negative)
- `ⓜ` = mirrored from a membership payment (read-only)
- `⋮` row menu: View, Edit (manual only), Void, Download receipt

**Notes**

- **Filter row stays visible** when scrolling (sticky). Defaults to "This month" + "Include mirrored = on".
- **Filtered total** under the filter strip — recomputed on every filter change. Helps confirm "is the math right?" before exporting.
- **Export dropdown** offers CSV, XLSX, and copy-to-clipboard summary.
- **Search** matches against payee/payer, reference no, description.
- **Empty state**: "No transactions match these filters." with a `Clear filters` link.

---

## 3. Transaction form — `/admin/accounting/transactions/create` (modal)

Used for both create and edit. Lives as a slide-over panel from the right (not a centered modal) so the underlying list stays readable.

```
                          ┌─────────────────────────────────────┐
                          │  Record income                    × │
                          │  ───────────────────────────────────│
                          │                                     │
                          │  Type:                              │
                          │  ● Income   ○ Expense               │
                          │                                     │
                          │  Date:    {2026-05-26       📅}     │
                          │                                     │
                          │  Category *                         │
                          │  {Choose category…           ▼}     │
                          │     Donations                       │
                          │       ├ Individual                  │
                          │       └ Corporate                   │
                          │     Grants                          │
                          │     Sponsorships                    │
                          │     …                               │
                          │                                     │
                          │  Amount (NPR) *  {0.00          }   │
                          │                                     │
                          │  Payer name      {…             }   │
                          │  Reference no    {…             }   │
                          │  Payment method  {Cash       ▼}     │
                          │                                     │
                          │  Description (EN)  {…           }   │
                          │  Description (NE)  {…           }   │
                          │                                     │
                          │  Receipt                            │
                          │  ┌─────────────────────────────┐    │
                          │  │  Drop file or click upload  │    │
                          │  │  (PNG, JPG, PDF — max 5 MB) │    │
                          │  └─────────────────────────────┘    │
                          │                                     │
                          │  ───────────────────────────────────│
                          │  (Cancel)              [Save entry] │
                          └─────────────────────────────────────┘
```

**Notes**

- **Slide-over from right** preserves the list context. Wide enough (~520 px) to be readable, narrow enough to keep ~60% of the list visible.
- **Type toggle at top** rebrands the rest of the form (`Record income` vs `Record expense` header; category picker filters to that type).
- **Category picker** is a searchable combobox that shows the 1-level hierarchy visually.
- **Receipt area** uses Livewire's existing file-upload pattern (private storage, `accounting/receipts/`).
- **Bilingual descriptions** are both optional — EN+NE present per platform convention but treasurers usually only fill EN.
- **Void path** (edit mode only, for non-mirrored rows): a destructive `Void this entry` link at the bottom opens a small confirm with a required reason.

**Edit-mode differences**
- Header reads `Edit entry · #4823`
- Date and amount editable
- For mirrored rows: every field is read-only, the receipt area is replaced with "View source payment →"

---

## 4. Categories — `/admin/accounting/categories`

A two-column layout: income on the left, expense on the right. Drag-to-reorder. System categories show a lock icon.

```
┌────────────────────────────────────────────────────────────────────────────┐
│  Categories                                                                │
├────────────────────────────────────────────────────────────────────────────┤
│                                                                            │
│  ┌─ INCOME ──────────────────────┐  ┌─ EXPENSE ───────────────────────┐    │
│  │                               │  │                                 │    │
│  │ ⋮⋮  🔒  Membership Income  ●  │  │ ⋮⋮  🔒  Salaries & Wages    ●  │    │
│  │ ⋮⋮  🔒  Donations          ●  │  │ ⋮⋮  🔒  Rent                ●  │    │
│  │     ⋮⋮      Individual     ●  │  │ ⋮⋮  🔒  Utilities           ●  │    │
│  │     ⋮⋮      Corporate      ●  │  │ ⋮⋮  🔒  Office Supplies     ●  │    │
│  │ ⋮⋮  🔒  Grants             ●  │  │ ⋮⋮  🔒  Travel & Transport  ●  │    │
│  │ ⋮⋮  🔒  Sponsorships       ●  │  │ ⋮⋮  🔒  Events              ●  │    │
│  │ ⋮⋮  🔒  Service Revenue    ●  │  │ ⋮⋮  🔒  Marketing           ●  │    │
│  │ ⋮⋮  🔒  Interest Income    ○  │  │ ⋮⋮  🔒  Professional Fees   ●  │    │
│  │ ⋮⋮  🔒  Other Income       ●  │  │ ⋮⋮  🔒  Bank Charges        ●  │    │
│  │                               │  │ ⋮⋮  🔒  Other Expenses      ●  │    │
│  │ [+ Add income category]       │  │                                 │    │
│  │                               │  │ [+ Add expense category]        │    │
│  └───────────────────────────────┘  └─────────────────────────────────┘    │
│                                                                            │
└────────────────────────────────────────────────────────────────────────────┘
```

**Row breakdown**
- `⋮⋮` drag handle (deeper indent = child of parent above)
- `🔒` system row (cannot be deleted — only deactivated)
- coloured swatch (collapses into the row name itself, not shown separately)
- `●` / `○` active / inactive toggle
- click a row → opens an inline edit popover with name (EN/NE), parent picker, colour, icon, active toggle, delete button (greyed if system)

**Notes**

- **Inline reorder** persists on drop (Livewire dispatches `reorder([id1, id2, ...])`).
- **No "Save" button** — every change auto-saves with a toast.
- **Two-column side-by-side** mirrors how the form's category picker works (income vs expense are mutually exclusive).
- **Child rows** indent visually; parent picker in the edit popover caps depth at 1.

---

## 5. Reports — `/admin/accounting/reports`

The "show me the numbers" page. More analytical than the dashboard.

```
┌────────────────────────────────────────────────────────────────────────────┐
│  Reports                                                                   │
├────────────────────────────────────────────────────────────────────────────┤
│  Period: ● This month  ○ Fiscal year  ○ Custom range                       │
│  From {2026-05-01}  →  To {2026-05-31}                       (Export ▼)    │
├────────────────────────────────────────────────────────────────────────────┤
│                                                                            │
│  Summary                                                                   │
│  ┌────────────────────────────────────────────────────────────────────┐    │
│  │  Income                                  NPR 142,500               │    │
│  │  Expense                                 NPR  68,200               │    │
│  │  Net                                     NPR +74,300               │    │
│  │  Transactions                            87 (12 mirrored, 75 manual)│   │
│  └────────────────────────────────────────────────────────────────────┘    │
│                                                                            │
│  By category                                                               │
│  ┌────────────────────────────────────────────────────────────────────┐    │
│  │  Income                          Amount      Count    % of income  │    │
│  │  ─────────────────────────────────────────────────────────────     │    │
│  │  Donations                       54,000      18       38%          │    │
│  │  ├ Individual                    32,000      14       22%          │    │
│  │  └ Corporate                     22,000       4       16%          │    │
│  │  Membership Income               44,500      30       31%          │    │
│  │  Service Revenue                 26,000       6       18%          │    │
│  │  Sponsorships                    12,800       2        9%          │    │
│  │  Other Income                     5,200       2        4%          │    │
│  │                                                                    │    │
│  │  Expense                         Amount      Count    % of expense │    │
│  │  ─────────────────────────────────────────────────────────────     │    │
│  │  Salaries & Wages                28,000       1       41%          │    │
│  │  Rent                            22,000       1       32%          │    │
│  │  Utilities                        8,200       4       12%          │    │
│  │  Office Supplies                  6,000       3        9%          │    │
│  │  Other                            4,000       2        6%          │    │
│  └────────────────────────────────────────────────────────────────────┘    │
│                                                                            │
│  Month-by-month (FY view only)                                             │
│  ┌────────────────────────────────────────────────────────────────────┐    │
│  │  Month     Income    Expense    Net                                │    │
│  │  Jul       …         …          …                                  │    │
│  │  Aug       …         …          …                                  │    │
│  │  …                                                                 │    │
│  └────────────────────────────────────────────────────────────────────┘    │
└────────────────────────────────────────────────────────────────────────────┘
```

**Notes**

- **Three period presets** drive the entire page. "Custom range" reveals the date pickers; the others hide them.
- **Summary block** is the headline.
- **By-category table** groups parent + children. Click any row → drilldown to filtered transactions list.
- **Month-by-month grid** only renders for the fiscal-year period preset (it's redundant for a single month).
- **Export** offers the same period + filter context: CSV / XLSX / printable summary HTML.

---

## 6. Settings — `/admin/accounting/settings`

A one-form page; lives in the sidebar but rarely visited after onboarding.

```
┌────────────────────────────────────────────────────────────────────────────┐
│  Accounting Settings                                                       │
├────────────────────────────────────────────────────────────────────────────┤
│                                                                            │
│  Fiscal year                                                               │
│  ┌──────────────────────────────────────────────────────────────────┐      │
│  │  Start month     {Shrawan (Jul/Aug)        ▼}                    │      │
│  │  Affects: dashboard, reports period grouping                     │      │
│  └──────────────────────────────────────────────────────────────────┘      │
│                                                                            │
│  Membership payment mirror                                                 │
│  ┌──────────────────────────────────────────────────────────────────┐      │
│  │  [ ✓ ]  Automatically record successful membership payments as   │      │
│  │         income transactions.                                     │      │
│  │                                                                  │      │
│  │  When enabled, every successful membership payment creates a     │      │
│  │  read-only entry in the cashbook under the "Membership Income"   │      │
│  │  category. Reversals automatically void the matching entry.      │      │
│  │                                                                  │      │
│  │  Currently mirroring  4,128  payments.    [Re-run backfill]      │      │
│  └──────────────────────────────────────────────────────────────────┘      │
│                                                                            │
│  Dashboard                                                                 │
│  ┌──────────────────────────────────────────────────────────────────┐      │
│  │  Chart range     {Last 12 months  ▼}   (3 / 6 / 12 / 24 months)  │      │
│  └──────────────────────────────────────────────────────────────────┘      │
│                                                                            │
│  Receipts                                                                  │
│  ┌──────────────────────────────────────────────────────────────────┐      │
│  │  [ ○ ]  Require a receipt for expenses above  {0          } NPR  │      │
│  │  When enabled, the expense form will refuse to save without an   │      │
│  │  attached receipt above this threshold.                          │      │
│  └──────────────────────────────────────────────────────────────────┘      │
│                                                                            │
│                                                       [Save settings]      │
└────────────────────────────────────────────────────────────────────────────┘
```

**Notes**

- **Fiscal-year picker** is Nepali-aware: dropdown labels are bilingual (`Shrawan (Jul/Aug)`).
- **Mirror block** doubles as an audit ("currently mirroring 4128 payments") + a maintenance action (re-run backfill).
- **Receipts threshold** is the future-policy hook flagged as an open question in the spec.
- **Save settings** flushes the `Settings` cache (per `reference_settings_api.md`).

---

## Cross-cutting elements

### Sidebar entry (existing `dashboard.blade.php`)

```
…
Accounting                            (icon: 🧮 calculator · colour: emerald)
  • Dashboard
  • Transactions
  • Categories
  • Reports
  • Settings
…
```

Conditional on `$modules['accounting'] ?? false`. Each sub-item further gated by its permission.

### Toast messages (existing `InteractsWithToasts` trait)

- "Entry recorded · NPR 5,000 income to Donations"
- "Entry voided · reason saved"
- "Category reordered"
- "Settings saved"
- "Exported 312 transactions to accounting-export-2026-05-26.xlsx"

### Empty states

Each page has a designed empty state. The dashboard's is the most prominent (greets a new tenant). The transaction list's is filter-aware ("no results match your filters · Clear filters").

### Loading states

Use the existing Livewire `wire:loading` pattern. Charts render a skeleton box while ApexCharts initialises.

### Accessibility notes (per `feature_a11y_audits.md`-style conventions seen in the repo)

- Every interactive element has a discernible name (`aria-label` on icon-only buttons)
- Skip-to-content link respected
- Filter form labels associated with inputs
- Chart components include a hidden `<table>` fallback summarising the data (screen readers + no-JS — see `feedback_vite_lazy_assets_brittle.md`)
- Colour is never the sole indicator — every `IN` / `OUT` chip pairs colour with the abbreviation

---

## What's still open

The **structure** above is locked. The **look** (palette, typography, spacing, chart styling, card chrome) is yours to direct.

Specific points that would unlock the visual layer:

1. **Primary accent** — design currently assumes `emerald`. Want a different brand accent?
2. **Card chrome** — sharp rectangles per existing convention, or softer rounded? Drop-shadow yes/no?
3. **KPI emphasis** — money-front (large numerals) or label-front (large labels)?
4. **Chart colour palette** — match brand, or use semantic green/red across income/expense?
5. **Slide-over vs centered modal** for the form — slide-over is in the wireframe; happy to flip if you prefer.
6. **Dashboard CTAs** — placement (top-right, bottom, both), labels, icon-only vs labelled.
7. **Mobile-shrink** — leave responsive squishing as-is for now, or commit to a tablet layout?
8. **Bilingual placement** — show EN and NE side-by-side everywhere, or NE-on-toggle?
