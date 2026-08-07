# Loan Module Overview

## Purpose

We are adding a small Loan Module inside the tenant admin panel of FewaOMS.

This module is mainly for cooperative organizations. In a cooperative, the organization gives loans to its members and then tracks repayment, due dates, reminders, overdue payments, and loan completion.

This first version should not become a full banking or accounting system. It should be a clean loan tracking and reminder system.

The module should help the cooperative answer:

- Which member took a loan?
- How much loan did they take?
- What is the interest rate?
- How long is the loan duration?
- How much should the member pay each installment?
- When is the next due date?
- How much has already been paid?
- How much is still remaining?
- Who is overdue?
- Which members should receive reminders?

---

## Core Decision

We will use **auto-calculated installment amounts** using **reducing balance calculation**.

Admin will not manually enter installment amount.

Admin enters loan terms, and the system automatically generates the repayment schedule.

Reducing balance means interest is calculated on the **remaining principal balance**, not on the original full loan amount every month.

Simple meaning:

- At the beginning, remaining balance is high, so interest is higher.
- As the member pays installments, principal balance decreases.
- Because principal decreases, interest also decreases over time.

---

## Simple Real-Life Flow

Ram is a member of a cooperative.

Ram takes a loan of NPR 50,000.

Admin opens tenant admin panel and goes to:

```text
Loans > Add Loan
```

Admin enters:

- Member
- Loan amount
- Yearly interest rate
- Loan duration
- Repayment frequency
- First due date
- Loan purpose
- Notes

System calculates the repayment schedule using reducing balance logic.

Ram sees the loan and repayment schedule in the mobile app.

Before each due date, Ram gets a notification.

Ram pays an installment.

Admin records the repayment.

System updates:

- Paid amount
- Remaining balance
- Next due date
- Installment status

If Ram does not pay on time, his loan appears in the overdue list.

When all installments are paid, the loan becomes completed.

---

## Module Location

This module belongs to the tenant side only.

It should appear inside the tenant admin panel, not superadmin.

Suggested tenant admin menu:

```text
Tenant Admin Panel
└── Loans
    ├── Dashboard
    ├── Add Loan
    ├── Active Loans
    ├── Repayments
    ├── Overdue Loans
    └── Loan History
```

Suggested mobile app menu:

```text
Member Mobile App
└── My Loans
    ├── Active Loan Details
    ├── Repayment Schedule
    ├── Payment History
    └── Notifications
```

---

## Admin Features

### 1. Loan Dashboard

The loan dashboard should show a quick summary of cooperative loan activity.

Suggested dashboard cards:

- Total active loans
- Total disbursed amount
- Total outstanding amount
- Total collected amount this month
- Due this week
- Overdue loans
- Completed loans

The dashboard should help admin quickly know what needs attention today.

---

### 2. Add Loan

Admin can create a new loan for a member.

Required fields:

- Member
- Loan amount
- Loan purpose
- Yearly interest rate
- Loan duration
- Duration unit, preferably months for MVP
- Repayment frequency, monthly for MVP
- First due date
- Disbursement date
- Notes

System should calculate:

- Installment amount
- Total payable amount
- Total interest estimate
- Installment-wise repayment schedule
- Principal and interest split per installment
- Remaining balance after each installment

Before saving, admin should see a preview of the generated repayment schedule.

---

### 3. Repayment Schedule Generation

After loan creation, the system generates installment rows.

Each installment should have:

- Installment number
- Due date
- Opening principal balance
- Principal amount
- Interest amount
- Total installment amount
- Paid amount
- Remaining amount
- Closing principal balance
- Status

Possible installment statuses:

- Upcoming
- Due
- Paid
- Partially paid
- Overdue

---

### 4. Active Loans List

Admin can view all active loans.

Useful columns:

- Member name
- Loan amount
- Interest rate
- Duration
- Outstanding balance
- Next due date
- Next installment amount
- Status

Useful filters:

- Active
- Overdue
- Completed
- Member
- Date range

---

### 5. Loan Detail Page

Admin can open one loan and see full details.

Sections:

- Loan summary
- Member details
- Repayment schedule
- Payment history
- Notes
- Notification history, optional for later

Important summary values:

- Original loan amount
- Total paid
- Total interest paid
- Remaining principal
- Current outstanding
- Next due date
- Current status

---

### 6. Record Repayment

Admin can record payment received from a member.

Fields:

- Payment amount
- Payment date
- Payment method
- Receipt number or reference number
- Notes

Payment methods for MVP:

- Cash
- Bank deposit
- Cheque
- Digital wallet
- Other

System should apply the payment to the earliest unpaid installment first.

The system should support:

- Exact installment payment
- Partial payment
- Advance payment

After payment, system updates:

- Paid amount
- Remaining amount
- Installment status
- Loan outstanding balance
- Loan status if fully paid

---

### 7. Overdue Loans

Admin can view loans with unpaid installments after due date.

Useful columns:

- Member name
- Loan number
- Due date
- Due amount
- Days overdue
- Phone number
- Outstanding balance

This should become the daily follow-up screen for cooperative staff.

---

### 8. Loan Completion

When all installments are fully paid, the system marks the loan as completed.

Completed loans should remain visible in loan history.

---

## Member Mobile App Features

The member should be able to see only their own loan information.

Suggested screens:

### 1. My Loans

Shows active and completed loans.

For each loan:

- Loan amount
- Status
- Remaining balance
- Next due date
- Next installment amount

### 2. Loan Detail

Shows:

- Loan amount
- Interest rate
- Duration
- Total paid
- Remaining balance
- Next due date
- Repayment schedule

### 3. Payment History

Shows previous repayments:

- Payment date
- Amount
- Payment method
- Receipt or reference number

### 4. Notifications

Member receives notifications for:

- Loan created or disbursed
- Upcoming installment
- Due today
- Overdue installment
- Payment received
- Loan completed

Suggested reminder schedule for MVP:

- 3 days before due date
- On due date
- 1 day after due date if unpaid

---

## Reducing Balance Calculation Requirement

The system should generate the repayment schedule using reducing balance logic.

Inputs:

- Principal amount
- Annual interest rate
- Duration in months
- Repayment frequency, monthly for MVP
- First due date

The system should calculate installment using EMI-style reducing balance formula for monthly repayments.

Formula concept:

```text
Monthly interest rate = annual interest rate / 12 / 100
Number of installments = duration in months
EMI / installment = calculated from principal, monthly interest rate, and number of installments
```

Each installment should split payment into:

- Interest portion = remaining principal × monthly interest rate
- Principal portion = installment amount − interest portion
- Closing balance = opening balance − principal portion

The final installment may need a small adjustment because of rounding.

All money values should be stored carefully with decimal precision.

---

## Example

Loan amount: NPR 50,000

Annual interest rate: 12%

Duration: 10 months

Repayment frequency: Monthly

System should calculate:

- Monthly installment amount
- Principal and interest split for each month
- Remaining principal after each payment
- Total payable amount
- Total interest amount

Member sees this schedule in the mobile app.

Admin uses this schedule to track repayments.

---

## MVP Scope

Build these first.

### Admin Side

- Loan dashboard
- Add loan
- Auto repayment schedule generation using reducing balance
- Active loan list
- Loan detail page
- Record repayment
- Overdue loan list
- Completed loan history

### Member App / API Side

- View my loans
- View loan details
- View repayment schedule
- View payment history
- Receive due reminders

---

## Out of Scope for First Version

Do not build these in MVP unless specifically requested later:

- Complex accounting ledger
- Online loan payment gateway
- Collateral management
- Guarantor workflow
- Penalty automation
- Loan restructuring
- Credit scoring
- Multi-level approval workflow
- Legal document generation
- Write-off accounting

These can be added later after the basic loan flow is stable.

---

## Important System Rules

- This is a tenant-level module.
- Loan data must stay inside the tenant database.
- Superadmin should not manage individual tenant loans.
- Admin UI should use Laravel + Livewire, not admin REST API.
- Mobile app APIs should use `/api/v1/*`.
- API responses should follow the existing FewaOMS API envelope.
- User-facing content should support English/Nepali where relevant.
- Notifications should use the existing notification pattern if available.
- The module should respect the existing member/user structure.

---

## Suggested Statuses

### Loan Statuses

- Draft
- Active
- Completed
- Overdue
- Cancelled

### Installment Statuses

- Upcoming
- Due
- Paid
- Partially paid
- Overdue

### Payment Statuses

- Recorded
- Reversed, optional later

---

## Final Definition

We are building a tenant-level cooperative loan tracking and reminder module.

Admin creates member loans by entering loan amount, interest rate, duration, and due date.

System auto-generates a reducing-balance repayment schedule.

Members can view their loans and repayment schedule in the mobile app.

System sends due reminders.

Admin records repayments.

System tracks remaining balance, overdue installments, and completed loans.
