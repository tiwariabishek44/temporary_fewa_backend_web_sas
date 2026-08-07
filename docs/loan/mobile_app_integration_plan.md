# Loan Module — Mobile App Integration Plan

> **Context:** The loan module is fully live on the web (admin panel + REST API).  
> The Flutter app just needs to **consume the existing API** — no backend changes needed.

---

## What the API gives you (read-only, member-scoped)

All endpoints require a **Bearer token** (Sanctum) and are under `/api/v1/`.

| Endpoint | What it returns |
|---|---|
| `GET /loans` | List of the logged-in member's loans |
| `GET /loans/{id}` | Full detail: loan + installment schedule + next due + payment history |
| `GET /loans/{id}/installments` | Installment schedule only |
| `GET /loans/{id}/payments` | Payment history only |

> **Important:** These are read-only. The member cannot apply for a loan or make a payment through the API — that is admin-managed on the web side.

---

## Key data you'll work with

### Loan object (from `/loans` list)
```
id, loan_number          → e.g. "LN-2026-0001"
principal_amount         → original loan amount (NPR)
annual_interest_rate     → e.g. 12.0 (percent)
duration_months          → e.g. 24
installment_amount       → monthly EMI
total_payable_amount     → principal + total interest
total_paid_amount        → how much has been paid so far
outstanding_balance      → what is still owed
disbursement_date        → when money was given (YYYY-MM-DD)
first_due_date           → first EMI due date
last_due_date            → last EMI due date
purpose                  → reason for loan
status                   → "draft" | "active" | "overdue" | "completed" | "cancelled"
next_due_date            → next EMI due date (null if all paid)
next_installment_amount  → amount due on next_due_date
completed_at             → timestamp if fully repaid
```

### Installment object (from `/loans/{id}`)
```
installment_number       → 1, 2, 3 ...
due_date                 → YYYY-MM-DD
installment_amount       → total due for this installment
principal_amount         → principal portion
interest_amount          → interest portion
paid_amount              → how much was paid
remaining_amount         → still owed on this installment
status                   → "pending" | "partial" | "paid" | "overdue"
paid_at                  → timestamp when fully paid
```

### Payment object (from `/loans/{id}`)
```
amount                   → NPR amount paid
payment_date             → YYYY-MM-DD
payment_method           → e.g. "cash", "bank_transfer"
receipt_number           → optional
reference_number         → optional
notes                    → optional
```

---

## Screens to build

### 1. Loan List Screen
**Route:** `/loans`

Show one card per loan. If the member has no loans, show an empty state.

Each card should display:
- Loan number + status badge (color-coded)
- Principal amount
- Outstanding balance
- Next due date + next installment amount (if status is `active` or `overdue`)
- A progress indicator: `total_paid_amount / total_payable_amount`

**Status badge colors (suggested):**
- `active` → blue/green
- `overdue` → red
- `completed` → grey/green
- `draft` → yellow
- `cancelled` → grey

Tap a card → go to Loan Detail Screen.

---

### 2. Loan Detail Screen
**Route:** `/loans/{id}`

Call `GET /loans/{id}` — it returns everything in one shot.

**Sections to show:**

**Header summary card:**
- Loan number, purpose, status badge
- Principal → Total payable → Outstanding balance
- Disbursement date, First/Last due date

**Next Payment card** (show only if `next_due_date` is not null):
- Due date (highlight in red if overdue)
- Amount due (`next_installment_amount`)

**Installment Schedule tab / section:**
- Show all installments in order
- Each row: `#N | Due date | EMI amount | Paid | Remaining | Status`
- Color rows: paid = grey, overdue = red/orange, pending = normal

**Payment History tab / section:**
- Show all past payments in reverse date order
- Each row: `Date | Amount | Method | Receipt#`

---

### 3. (Optional) Installment Detail Bottom Sheet
If you want more detail on a single installment, tap a row to show:
- Principal + Interest breakdown
- Opening balance → Closing balance
- Paid at timestamp

---

## Flow diagram

```
Member taps "Loans" in bottom nav
        |
        v
  GET /api/v1/loans
        |
   +----+----+
   |         |
No loans   Has loans
   |         |
Empty      Loan list cards
state      (scroll)
                |
            Tap a loan
                |
                v
      GET /api/v1/loans/{id}
                |
        Loan Detail Screen
         [Summary | Schedule | Payments]
```

---

## Handling the module guard

The loans endpoints are behind a **module guard** — if the organisation has not enabled the loans module, the API returns a `404`. 

In your Flutter app:
- If `GET /loans` returns 404 → hide the Loans section from the nav entirely
- You can check this once at login/app start and store it in your app state

---

## Localization note

- Send `?lang=en` or `?lang=ne` on every request (same as you do for other modules)
- The loan fields are not bilingual (they are numbers/dates/enums), so no special handling needed beyond currency formatting

---

## Currency formatting

All amounts are in **NPR (Nepalese Rupees)**. Format them consistently:
- `NPR 12,500.00` or `रू १२,५००` depending on locale

---

## Implementation order (suggested)

1. **Add API methods** in your loan repository/service class:
   - `fetchLoans()` → `GET /loans`
   - `fetchLoanDetail(id)` → `GET /loans/{id}`

2. **Build Loan List Screen** — simplest, just a list of cards

3. **Build Loan Detail Screen** — tab layout (Summary / Schedule / Payments)

4. **Wire to bottom nav** — add "Loans" tab, guarded by module check

5. **Empty + error states** — no loans, network error, module disabled

---

## What you do NOT need to implement

- Loan application form (admin creates loans only)
- Payment entry (admin records payments only)
- Any POST/PUT/DELETE calls — the API is read-only for members

---

## What members cannot see or do — ever

This app is **read-only** for members. The following are admin-only operations and must **never** be exposed in the Flutter app, even as disabled UI.

### Actions members cannot take
| Action | Why it's admin-only |
|---|---|
| Apply for a loan | Loans are created by admin after physical/manual approval |
| Edit loan details (amount, rate, duration) | Admin sets these at disbursement time |
| Record or enter a payment | Payments are entered by admin/cashier on the web panel |
| Approve or reject a loan | Admin workflow only |
| Cancel a loan | Admin-only operation |
| Modify installment schedule | Admin adjusts this; member sees the result |
| Upload payment receipts | Not supported; member has no payment entry endpoint |
| Request a top-up or extension | No such API endpoint exists |

### Data members cannot see
| Data | Reason |
|---|---|
| Other members' loans | Every endpoint is scoped to the authenticated member — no member ID switching |
| Internal admin notes or remarks on a loan | Not returned by any member-facing API response |
| Soft-deleted / cancelled installments (internal) | API already filters these out; no need to show deleted rows |
| Admin user who approved / disbursed the loan | Not exposed in the member API |
| Raw ledger / accounting entries | Backend-only; no API endpoint for members |
| Profit/loss or interest income figures | Organization-level data, not member data |

### UI elements to leave out
- No "Apply for Loan" button or FAB anywhere
- No "Make Payment" button on loan detail or installment rows
- No "Edit" / "Delete" icons on any loan or installment
- No admin panel link or shortcut
- No fields that say "approved by", "disbursed by", or internal processing metadata
- Do not show loans with status `draft` — those have not been disbursed yet and the member should not be aware of pending admin drafts. Only show `active`, `overdue`, `completed`, and `cancelled`.

### Error states to handle silently
- If the module is disabled (API returns `404`) → hide Loans from nav, show nothing
- If a loan the member tries to open no longer exists → show "Loan not found" and go back; do not expose the raw 404 to the member
- Never show raw API error messages to the member; translate to friendly copy

---

> **Rule of thumb:** If the action changes data or involves an admin decision, it belongs on the web admin panel — not in the Flutter app.
