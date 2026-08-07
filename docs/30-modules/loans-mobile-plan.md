# Loans module — mobile app implementation plan

**Audience:** the engineer working on the Fewa OMS Flutter app.
**Server state at time of writing:** loans module just shipped two changes — admin-creatable repayment frequencies and admin-configurable reminder schedule. This plan is everything the mobile app needs to absorb those changes.
**Effort estimate:** half a day to a day, depending on how the existing notification handler is structured.

---

## 1. What changed on the server (and why it matters to you)

### 1.1 Loans are no longer always monthly

Each `Loan` now carries two new fields that describe its repayment cadence:

| Field | Type | Example |
|---|---|---|
| `interval_unit` | enum: `days` \| `weeks` \| `months` | `months` |
| `interval_count` | int ≥ 1 | `3` (quarterly), `1` (monthly), `45` (every 45 days) |
| `repayment_frequency.name` | string | `"Quarterly"`, `"Every 45 days"` |

The `due_date` on each installment is already correctly stepped server-side (so installment 2 of a quarterly loan is 3 months after installment 1). You do not compute period steps locally.

### 1.2 Reminder notifications are admin-configurable

The set of reminder "stages" (5 days before, due today, 3 days overdue, etc.) used to be hardcoded in the server. It is now driven by admin-editable rows in `loan_notification_rules`. Admins can:

- Disable any stage.
- Add new stages (e.g. "10 days before due", "21 days overdue").
- Change the title/body the member sees.
- Configure "recurring every N days" tails on overdue rules.

**Consequence for the mobile app:** the list of `reminder_stage` slug values is no longer a closed set. Any client-side `switch (reminder_stage) { case ... }` will silently drop new admin-defined stages. We need to switch to robust, data-driven handling.

A new top-level data key, `days_from_due` (signed integer), is now included in every loan reminder notification specifically so the client can categorize correctly without hardcoding.

---

## 2. Required API extension (do this first)

The `/api/v1/loans/{loan}` and `/api/v1/loans` endpoints currently do not expose the new frequency fields. Add them to the API resource.

### 2.1 File to edit

`app/Http/Resources/Api/V1/Loans/LoanResource.php` (Laravel side, in this repo).

### 2.2 Add this block to the resource's `toArray()` return

```php
'repayment_frequency' => [
    'name' => $this->whenLoaded('repaymentFrequency', fn () => $this->repaymentFrequency?->name),
    'interval_unit' => $this->interval_unit,           // "days" | "weeks" | "months" | null
    'interval_count' => $this->interval_count !== null ? (int) $this->interval_count : null,
],
```

### 2.3 Eager-load the relation

In `app/Http/Controllers/Api/V1/Loans/LoanController.php`, on both `index()` and `show()`, add `->with('repaymentFrequency')` to the query so the field comes out without N+1.

### 2.4 Update the API tester registry

Per project convention ([AGENTS.md § API Tester Registration](../../AGENTS.md)), append/edit the matching entry in `database/seeders/ApiEndpointDescriptionsSeeder.php` to reflect the new response shape, then run:

```bash
php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

### 2.5 Test it

A new feature test or extension of `tests/Feature/Api/V1/Loans/LoanApiTest.php` asserting that the new block is in the response. Example assertion:

```php
$response->assertJsonPath('data.repayment_frequency.name', 'Quarterly');
$response->assertJsonPath('data.repayment_frequency.interval_unit', 'months');
$response->assertJsonPath('data.repayment_frequency.interval_count', 3);
```

---

## 3. Mobile app changes

### 3.1 Loan detail screen — show the actual cadence

Find every place in the Flutter app that currently displays "Monthly" or "Monthly Installment" hardcoded for loans (likely in the loan-detail widget, the schedule list header, and maybe the dashboard's "next installment" tile). Replace with logic that uses the new fields from the API response:

**Pseudocode for the label-builder helper:**

```dart
String loanCadenceLabel(Loan loan, Locale locale) {
  // 1. Prefer the admin's chosen name if present — it's already in the
  //    cooperative's language and may say something specific like
  //    "Quarterly", "Every 45 days", or "साप्ताहिक".
  final name = loan.repaymentFrequency?.name;
  if (name != null && name.isNotEmpty) return name;

  // 2. Fallback: derive from interval pair.
  final unit = loan.repaymentFrequency?.intervalUnit;
  final count = loan.repaymentFrequency?.intervalCount ?? 1;
  if (unit == null) return locale.languageCode == 'ne' ? 'किस्ता' : 'Installment';

  // 3. Localized unit suffix.
  final unitLabel = switch (unit) {
    'days' => locale.languageCode == 'ne' ? 'दिन' : 'day(s)',
    'weeks' => locale.languageCode == 'ne' ? 'हप्ता' : 'week(s)',
    'months' => locale.languageCode == 'ne' ? 'महिना' : 'month(s)',
    _ => '',
  };
  return '$count $unitLabel';
}
```

Use this helper in:

- The loan summary card ("Monthly Installment of NPR X" → use `loanCadenceLabel(loan, locale)` for the cadence prefix).
- The schedule list section title.
- Anywhere the cadence is presented to the user.

**Do not compute next due dates locally.** The server already returns `next_due_date` and the full installment list with correct per-row due dates. Display those verbatim.

### 3.2 Notification handling — stop hardcoding stages

#### Existing code probably looks like this

```dart
// FRAGILE — will silently drop new admin-defined stages
switch (data['reminder_stage'] as String) {
  case 'due_soon_5_days':
  case 'due_soon_3_days':
  case 'due_tomorrow':
    icon = Icons.info; color = Colors.blue; bucket = 'upcoming';
  case 'due_today':
    icon = Icons.warning; color = Colors.amber; bucket = 'due';
  case 'overdue_1_day':
  case 'overdue_3_days':
  case 'overdue_7_days':
  case 'overdue_weekly':
    icon = Icons.error; color = Colors.red; bucket = 'overdue';
}
```

#### Replace with this

```dart
// Robust to any admin-defined stage.
final int? daysFromDue = (data['days_from_due'] as num?)?.toInt();

({IconData icon, Color color, String bucket}) classify;
if (daysFromDue == null) {
  // Old notifications from before the upgrade may not have this field — fall
  // back to the top-level `type` for a safe default.
  classify = switch (notification.type) {
    'loan_installment_due_today' => (icon: Icons.warning, color: Colors.amber, bucket: 'due'),
    'loan_installment_overdue' => (icon: Icons.error, color: Colors.red, bucket: 'overdue'),
    _ => (icon: Icons.info, color: Colors.blue, bucket: 'upcoming'),
  };
} else if (daysFromDue < 0) {
  classify = (icon: Icons.info, color: Colors.blue, bucket: 'upcoming');
} else if (daysFromDue == 0) {
  classify = (icon: Icons.warning, color: Colors.amber, bucket: 'due');
} else {
  classify = (icon: Icons.error, color: Colors.red, bucket: 'overdue');
}
```

#### Always trust the server's title and body

The notification's `title_en` / `title_ne` / `body_en` / `body_ne` fields are now built from the admin-edited rule label + a localized template. Render them verbatim. Do not override based on `reminder_stage` slug matching.

#### Keep `reminder_stage` for analytics, not for branching

```dart
analytics.track('loan_reminder_received', {
  'stage': data['reminder_stage'],
  'days_from_due': daysFromDue,
  'loan_id': data['loan_id'],
});
```

### 3.3 Tap routing

Unchanged in principle, but confirm:

- Tapping a loan reminder navigates to the loan detail screen via `data.loan_id` (preferred) or `link` (fallback).
- If your detail screen can scroll to / highlight an installment row, also use `data.installment_id`.

### 3.4 Schedule list — header per installment

If the schedule list shows "Installment 4 — Monthly" or similar, replace the cadence half with the helper from §3.1.

---

## 4. Notification payload reference

This is the exact shape your `data` map will carry for loan reminders after the upgrade:

```json
{
  "type": "loan_installment_due_soon",
  "title_en": "Due in 5 days",
  "title_ne": "५ दिनमा बाँकी",
  "body_en": "Your loan installment of NPR 5,279.10 is due on 2026-06-15 (5 day(s) from today).",
  "body_ne": "तपाईंको NPR 5,279.10 ऋण किस्त मिति 2026-06-15 (आजबाट 5 दिनमा) बाँकी छ।",
  "link": "/loans/123",
  "data": {
    "notification_category": "loan",
    "reminder_stage": "due_soon_5_days",
    "loan_id": 123,
    "loan_number": "LN-2026-0007",
    "installment_id": 456,
    "installment_number": 4,
    "due_date": "2026-06-15",
    "remaining_amount": "5279.10",
    "days_from_due": -5
  }
}
```

| Top-level field | Stable? | Notes |
|---|---|---|
| `type` | Yes, finite set: `loan_installment_due_soon` / `loan_installment_due_today` / `loan_installment_overdue` | Safe for tap-routing, segregation by tab. |
| `title_en/ne`, `body_en/ne` | Server-built; render verbatim | Now driven by admin labels, never override. |
| `link` | Yes | `/loans/{loan_id}` |

| `data.*` field | Stable? | Notes |
|---|---|---|
| `notification_category` | Yes, always `"loan"` for loan reminders | Use to filter the notification feed. |
| `reminder_stage` | **Open set** | Don't branch UI on this. Use for analytics. |
| `days_from_due` | **NEW**, signed int | Use for categorization (upcoming / due / overdue). |
| `loan_id`, `installment_id`, `loan_number`, `installment_number` | Stable | For deep linking + display. |
| `due_date` | Stable, ISO date | Already in body, but useful for sorting. |
| `remaining_amount` | Stable, string-decimal | Already in body. |

---

## 5. Loan endpoint response reference (after §2)

```http
GET /api/v1/loans/123
```

```json
{
  "success": true,
  "data": {
    "id": 123,
    "loan_number": "LN-2026-0007",
    "principal_amount": "100000.00",
    "annual_interest_rate": "12.0000",
    "duration_months": 12,
    "repayment_frequency": {
      "name": "Quarterly",
      "interval_unit": "months",
      "interval_count": 3
    },
    "installment_amount": "26902.71",
    "total_payable_amount": "107610.84",
    "outstanding_balance": "80708.13",
    "next_due_date": "2026-09-15",
    "status": "active",
    "...": "...other existing fields unchanged..."
  }
}
```

The shape is purely additive — no existing field was removed, renamed, or changed in type. Old app versions that ignore the new block continue to work.

---

## 6. Out of scope (do NOT build mobile UI for these)

These features were deliberately not built on the server side, so no mobile UI either:

- Penalty / penal interest on overdue
- Partial-payment interest accrual visualization
- "Pay multiple installments at once" picker
- "Settle / payoff today" calculator
- Editing loan terms after creation

If a designer or stakeholder asks for one of these on mobile, redirect to the server team — it has to land server-side first.

---

## 7. Verification checklist

1. **API contract**
   - `curl /api/v1/loans/{id}` returns `data.repayment_frequency.{name,interval_unit,interval_count}`.
   - A loan created with frequency "Monthly" returns `interval_unit=months, interval_count=1`.
   - A loan created with a custom "Every 45 days" frequency returns `interval_unit=days, interval_count=45`.

2. **Loan detail screen**
   - Create three test loans (Monthly, Quarterly, Weekly) via admin.
   - Each loan shows its actual cadence in the schedule header — no longer hardcoded "Monthly".
   - Each loan's installment due dates step by the correct interval.

3. **Notification handling — known stages**
   - Trigger the daily reminder cron with a fresh fixture for each default stage (`due_soon_5_days`, `due_today`, `overdue_3_days`).
   - Each notification displays with the correct bucket icon/color (upcoming/due/overdue) AND with the admin's title verbatim.

4. **Notification handling — admin-added stage**
   - In the web admin, add a custom rule `offset_days = -10, label_en = "Due in 10 days"`.
   - Trigger the cron with a matching fixture.
   - Mobile app receives the notification with `data.reminder_stage = "due_in_10_days"`, `data.days_from_due = -10`.
   - It renders as "upcoming" (blue/info) with the admin's title — does NOT fall into an "unknown notification" error path.

5. **Notification handling — backward compat**
   - Send a synthetic notification missing `data.days_from_due` (simulating a pre-upgrade notification still cached locally).
   - Mobile app falls back to `type` mapping and still renders correctly.

6. **Tap routing**
   - Tapping any loan reminder lands on the correct loan detail screen.
   - If supported, the right installment row is highlighted.

---

## 8. Suggested PR sequence

1. **PR 1 (server, this repo):** §2 — extend `LoanResource` and `LoanController` to expose the frequency block, with a test. Merge first so the mobile app has data to consume.
2. **PR 2 (mobile, Flutter repo):** §3 + §4 — refactor loan detail label-building and notification classification. Includes the verification table in §7.

Both PRs are small and independent of each other once PR 1 is merged.

---

## Appendix A — Why `days_from_due` and not just `reminder_stage`?

Stages are admin-defined slugs and we explicitly want admins to invent new ones (e.g. "Due in 10 days", "Overdue 30 days") without us shipping a new app. `days_from_due` is a server-computed signed integer that already encodes everything the client needs to decide bucket + visual treatment, while leaving the stage slug free as a human-friendly identifier.

## Appendix B — Why keep `type` (the top-level field) closed?

The three `type` values (`loan_installment_due_soon`, `loan_installment_due_today`, `loan_installment_overdue`) are still picked server-side based on whether `days_from_due` is `<0`, `==0`, or `>0`. They're a stable, finite set and remain safe for tap-routing or push-notification channel keys. The mobile app may continue to use `type` as a coarse switch — just not `reminder_stage`.
