# Loan Due Notification Feature Plan

## Feature Name

Loan Due Reminder Notifications for Members and Admins

## Purpose

The loan module is already implemented on the web side. The current loan system has:

- Loan records
- Installment schedules
- Payment records
- Admin loan dashboard
- Member-facing loan APIs
- Existing reminder/overdue console commands

Now we are adding a proper notification flow so that:

1. Members receive reminders in the mobile app when their loan installment due date is near or overdue.
2. Admins also see those loan due reminders in the admin panel.
3. Reminders are sent multiple times if the member does not pay.
4. Reminders stop automatically after the installment is paid.

This is not a new loan module.

This is an extension of the existing loan module notification/reminder system.

---

## Current Context

The loan feature has already been pushed/merged on the web side.

Existing loan module includes:

- `Loan`
- `LoanInstallment`
- `LoanPayment`
- Admin Livewire pages
- API v1 loan controllers/resources
- Loan schedule calculator
- Payment service
- Console command for reminders
- Console command for overdue update
- Mobile integration documentation

So implementation should extend the existing loan reminder and notification system. Do not rebuild the loan module.

---

# Business Requirement

When a loan installment due date is near, the member should receive notification in the app.

The admin panel should also show the same kind of alert so the admin knows which members have upcoming or overdue payments.

Example:

A member has an installment due after 5 days.

The system should notify:

- Member: "Your loan installment is due in 5 days."
- Admin: "Member Ram has loan installment due in 5 days."

If the member still does not pay, the system should send more reminders.

---

# Required Reminder Schedule

Use this reminder schedule:

## Before Due Date

Send reminders:

```text
5 days before due date
3 days before due date
1 day before due date
```

## On Due Date

Send reminder:

```text
Due today
```

## After Due Date

If the installment is still unpaid, send overdue reminders.

Recommended overdue schedule:

```text
1 day after due date
3 days after due date
7 days after due date
Then every 7 days until paid
```

This gives enough repeated reminders without spamming the member every hour/day unnecessarily.

---

# Simple Data Flow

```text
Admin creates loan
        ↓
Loan installments are generated with due dates
        ↓
Laravel scheduler runs daily
        ↓
System checks unpaid installments
        ↓
System finds installments due soon / due today / overdue
        ↓
System creates notifications
        ↓
Notification goes to member app
        ↓
Notification also appears in admin panel
        ↓
If payment is recorded, remaining amount becomes zero
        ↓
Future reminders stop for that installment
```

---

# Technical Flow In Simple Terms

## 1. Admin Creates Loan

Admin creates loan from the web panel.

The system stores loan data in database.

Important tables/entities:

```text
loans
loan_installments
loan_payments
```

Each installment has important fields like:

```text
due_date
remaining_amount
status
```

These fields decide whether notification should be sent.

---

## 2. Scheduler Checks Loans Automatically

Laravel scheduler should run the loan reminder command automatically every day.

The command should check all tenants where loan module is installed.

For each tenant, it should check unpaid installments.

Basic condition:

```text
remaining_amount > 0
```

Only unpaid or partially unpaid installments should receive reminders.

Paid installments should not receive reminders.

---

## 3. System Detects Reminder Type

For each unpaid installment, system calculates:

```text
days_until_due = due_date - today
days_overdue = today - due_date
```

Then it decides reminder type:

```text
5 days before due    → due_soon_5_days
3 days before due    → due_soon_3_days
1 day before due     → due_tomorrow
due date today       → due_today
1 day after due      → overdue_1_day
3 days after due     → overdue_3_days
7 days after due     → overdue_7_days
weekly after overdue → overdue_weekly
```

---

## 4. System Creates Member Notification

For member, notification should be personal.

Example messages:

### 5 Days Before

```text
Title: Loan Installment Due Soon
Body: Your loan installment of NPR 5,000 is due on 2026-05-30.
```

### 1 Day Before

```text
Title: Loan Installment Due Tomorrow
Body: Your loan installment of NPR 5,000 is due tomorrow.
```

### Due Today

```text
Title: Loan Installment Due Today
Body: Your loan installment of NPR 5,000 is due today.
```

### Overdue

```text
Title: Loan Installment Overdue
Body: Your loan installment of NPR 5,000 was due on 2026-05-30 and is still unpaid.
```

Member notification should include enough metadata so mobile app can open the correct loan detail page.

Suggested notification metadata:

```text
loan_id
loan_number
installment_id
due_date
remaining_amount
notification_category = loan
notification_type = due_soon / due_today / overdue
```

---

## 5. System Creates Admin Notification

Admin notification should not say "your installment".

It should identify the member.

Example messages:

### Due Soon

```text
Title: Loan Installment Due Soon
Body: Ram Sharma has loan installment of NPR 5,000 due on 2026-05-30.
```

### Due Today

```text
Title: Loan Installment Due Today
Body: Ram Sharma has loan installment of NPR 5,000 due today.
```

### Overdue

```text
Title: Loan Installment Overdue
Body: Ram Sharma has overdue loan installment of NPR 5,000 from 2026-05-30.
```

Admin notification metadata should include:

```text
loan_id
loan_number
member_id
member_name
installment_id
due_date
remaining_amount
notification_category = loan
notification_type = due_soon / due_today / overdue
```

---

# Notification Channels

There are two different places notifications must appear.

## 1. Member App

Member should receive:

```text
Push notification
In-app notification list
```

Push notification means the phone shows notification even when app is closed.

In-app notification means the member can open app and see previous notifications inside notification screen.

## 2. Admin Panel

Admin should receive:

```text
Admin panel notification
```

Admin should be able to see loan alerts inside admin dashboard/panel.

If the admin panel already has notification bell/list, use that.

If there is no notification UI, create a simple admin notification page or list only if needed.

---

# Important: Avoid Duplicate Notifications

This is very important.

The system must not send the same notification repeatedly on the same day.

Bad behavior:

```text
Scheduler runs twice today
Member gets same loan due notification twice
```

Correct behavior:

```text
One reminder type per installment per recipient per day
```

Before creating notification, system should check whether same reminder was already sent.

Duplicate check should consider:

```text
recipient_user_id
installment_id
notification_type
sent_date
```

Example:

If 5-day-before reminder was already sent today for installment #4, do not send it again.

---

# Payment Should Stop Future Notifications

If admin records payment and installment becomes fully paid:

```text
remaining_amount = 0
```

or

```text
status = paid
```

Then future reminders should stop.

If member pays partially and remaining amount is still greater than zero, reminders should continue for the remaining amount.

---

# Backend Work

Backend is the main source of truth for this feature.

The mobile app should not calculate reminder schedules by itself.

Laravel should calculate due/overdue status and send notifications.

## Backend Tasks

1. Inspect existing loan reminder command.
2. Inspect existing notification system.
3. Extend reminder schedule to support:
   - 5 days before
   - 3 days before
   - 1 day before
   - due today
   - overdue repeated reminders
4. Create notification for member.
5. Create notification for admin users.
6. Include loan/installment metadata in notification payload.
7. Avoid duplicate notifications.
8. Ensure paid installments are skipped.
9. Ensure scheduler runs daily.
10. Add tests or manual verification data.

---

# Admin Panel Work

Admin panel should show loan due notifications.

## Admin Tasks

1. Reuse existing admin notification system if available.
2. Show loan reminder notifications to relevant admin users.
3. Notification should show:
   - member name
   - loan number
   - due date
   - remaining amount
   - status: due soon / due today / overdue
4. Admin should be able to click notification and open loan detail page if possible.
5. Do not create heavy new dashboard unless needed.
6. Do not create separate loan report for this task.

---

# Mobile App Work

Mobile app should receive and show loan notifications.

## Mobile Tasks

1. Register mobile device token with backend if push notification is supported.
2. Receive push notifications.
3. Show loan notifications in app notification screen.
4. When user taps a loan notification, open loan detail screen.
5. If loan detail cannot be opened, show friendly error.
6. Do not add loan payment feature.
7. Do not add loan application feature.
8. Do not allow member to modify loan data.

---

# Recommended Implementation Order

## Phase 1: Backend Notification Logic

Start with Laravel backend.

Tasks:

```text
1. Create new branch from latest main.
2. Inspect existing loan reminder command.
3. Inspect existing notification dispatcher/system.
4. Extend reminder schedule.
5. Add admin notification recipients.
6. Add duplicate prevention.
7. Add metadata payload.
8. Run command manually and verify notifications.
```

Suggested branch name:

```text
feature/loan-due-notifications
```

---

## Phase 2: Admin Panel Visibility

After backend notifications are being created:

```text
1. Check if admin notification bell/list already shows these notifications.
2. If yes, only polish title/body/link.
3. If no, add minimal admin notification view.
4. Make notification click open loan detail page if possible.
```

---

## Phase 3: Mobile App Push + Notification List

After backend is ready:

```text
1. Add/verify push notification setup.
2. Add device token registration if missing.
3. Add notification API consumption if needed.
4. Show loan notifications in notification list.
5. Tap notification opens loan detail page.
6. Test app closed/background/open states.
```

---

# What Not To Do

Do not rebuild the loan module.

Do not change loan creation logic.

Do not change loan payment logic.

Do not change installment calculation logic.

Do not make mobile calculate reminder dates.

Do not send notifications from Flutter directly.

Do not create duplicate notification tables if existing system exists.

Do not spam users with duplicate reminders.

Do not notify paid installments.

Do not expose admin-only loan actions in mobile app.

Do not add "Pay Now" button unless backend payment API exists.

Do not add "Apply for Loan" button.

Do not show raw API errors to members.

Do not hardcode one tenant only.

Do not ignore multi-tenant context.

Do not send other member's loan details to wrong user.

---

# Manual Testing Checklist

## Test 1: Upcoming Due Reminder

1. Create loan installment due after 5 days.
2. Run loan reminder command.
3. Confirm member notification is created.
4. Confirm admin notification is created.
5. Confirm notification message says due soon.

## Test 2: Due Today Reminder

1. Create loan installment due today.
2. Run reminder command.
3. Confirm member gets due today notification.
4. Confirm admin gets due today notification.

## Test 3: Overdue Reminder

1. Create unpaid installment with due date in past.
2. Run overdue update command.
3. Run reminder command.
4. Confirm overdue notification is created.

## Test 4: Paid Installment Should Not Notify

1. Create installment.
2. Mark it fully paid.
3. Run reminder command.
4. Confirm no notification is created.

## Test 5: Duplicate Prevention

1. Run reminder command once.
2. Confirm notification is created.
3. Run same command again on same day.
4. Confirm duplicate notification is not created.

## Test 6: Partial Payment

1. Create installment with remaining amount.
2. Record partial payment.
3. Confirm remaining amount is still greater than zero.
4. Run reminder command.
5. Confirm reminder uses remaining amount.

## Test 7: Admin Panel

1. Login as admin.
2. Open admin notification area.
3. Confirm loan notification appears.
4. Click notification.
5. Confirm it opens loan detail page if linking is implemented.

## Test 8: Mobile App

1. Login as member.
2. Confirm app receives notification.
3. Open notification list.
4. Tap loan notification.
5. Confirm loan detail page opens.
6. Confirm no admin-only actions are visible.

---

# Acceptance Criteria

The feature is complete when:

- Members receive loan due reminders.
- Admins receive loan due reminders.
- Reminders are sent before due date.
- Reminders are sent on due date.
- Reminders continue after due date until payment.
- Paid installments stop receiving reminders.
- Duplicate reminders are prevented.
- Notification contains loan/installment metadata.
- Admin panel can display the reminder.
- Mobile app can display the reminder.
- Tapping mobile notification can open loan detail if supported.
- Existing loan module behavior remains unchanged.

---

# Final Expected Result

The final system should work like this:

```text
Admin creates loan
        ↓
Installments are scheduled
        ↓
System automatically monitors due dates
        ↓
Member gets repeated reminders before/after due date
        ↓
Admin sees the same risk/collection reminder in panel
        ↓
When payment is recorded, reminders stop
```

This makes the loan module operational, not just informational.

The member is reminded on time.

The admin gets collection visibility.

The system avoids manual follow-up dependency.
