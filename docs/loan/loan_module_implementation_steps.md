# Loan Module Implementation Steps

## Goal

Implement a tenant-level Loan Module for FewaOMS.

This module is for cooperative tenants. It allows tenant admins to create member loans, auto-generate repayment schedules using reducing balance calculation, record repayments, track overdue installments, and expose loan data to the member mobile app.

This file explains **what to do in Web** and **what to do in App**.

---

# 1. Core Product Flow

## Full Flow

```text
Admin creates loan
↓
Admin selects member and enters loan terms
↓
System calculates reducing-balance repayment schedule
↓
System saves loan and installment schedule
↓
Member sees loan in mobile app
↓
System sends due reminders
↓
Member pays installment offline or through cooperative counter
↓
Admin records repayment
↓
System updates paid amount, remaining balance, and installment status
↓
If unpaid after due date, loan appears in overdue list
↓
When all installments are paid, loan becomes completed
```

---

# 2. Web Implementation Steps

The web side means Laravel + Livewire tenant admin panel and tenant API.

Important rule:

```text
Admin panel = Laravel + Livewire
Mobile app = /api/v1/*
```

Do not create admin REST APIs for admin panel actions.

---

## Step 1: Read Existing Project Structure

Before coding, inspect these areas:

```text
routes/tenant-web.php
routes/tenant-api.php
app/Livewire/Admin/
app/Http/Controllers/Api/V1/
app/Models/
app/Services/
app/Support/Api/
database/migrations/tenant/
database/seeders/
resources/views/livewire/admin/
```

Also check existing examples for:

```text
Member selection
Admin page layout
Notification system
API response envelope
Module registry / module gating
Permission system
```

---

## Step 2: Add Loan Module to Tenant System

Add a new tenant module called:

```text
loans
```

Purpose:

```text
Allow cooperative tenants to manage member loans.
```

Tasks:

- Register module in existing module registry/config if the system uses one.
- Add loan module to tenant/admin navigation.
- Add permission names if RBAC is required.
- Ensure tenant module gating works if the system uses module middleware.
- This module should only run inside tenant context.

Suggested permission names:

```text
loans.view
loans.create
loans.update
loans.record_payment
loans.delete
loans.view_reports
```

---

## Step 3: Create Tenant Database Tables

Create migrations under tenant migration path.

Suggested tables:

```text
loans
loan_installments
loan_payments
```

For MVP, avoid collateral, guarantors, restructuring, and penalties unless specifically requested later.

---

## Step 4: loans Table

Purpose:

```text
Stores one loan record for one member.
```

Suggested columns:

```text
id
loan_number
member_id
user_id, optional if member is linked with user
principal_amount
annual_interest_rate
duration_months
repayment_frequency
installment_amount
total_interest_amount
total_payable_amount
total_paid_amount
outstanding_balance
disbursement_date
first_due_date
last_due_date
purpose
status
notes
created_by_admin_id
completed_at
cancelled_at
timestamps
soft_deletes
```

Suggested statuses:

```text
draft
active
overdue
completed
cancelled
```

Notes:

- Use decimal columns for money.
- Use enough precision, for example decimal(14,2).
- `member_id` should reference existing members table.
- `loan_number` should be unique inside tenant DB.

---

## Step 5: loan_installments Table

Purpose:

```text
Stores generated repayment schedule for each loan.
```

Suggested columns:

```text
id
loan_id
installment_number
due_date
opening_balance
installment_amount
principal_amount
interest_amount
paid_amount
remaining_amount
closing_balance
status
paid_at
timestamps
```

Suggested statuses:

```text
upcoming
due
partially_paid
paid
overdue
```

Notes:

- Installments are generated when loan is created.
- Payment should be applied to earliest unpaid installment first.
- Final installment may need rounding adjustment.

---

## Step 6: loan_payments Table

Purpose:

```text
Stores repayment records made by members.
```

Suggested columns:

```text
id
loan_id
loan_installment_id, nullable
member_id
amount
payment_date
payment_method
receipt_number
reference_number
notes
recorded_by_admin_id
timestamps
```

Suggested payment methods:

```text
cash
bank_deposit
cheque
digital_wallet
other
```

Notes:

- One payment may cover one installment, partial installment, or multiple installments.
- For MVP, payment can be distributed automatically against earliest unpaid installments.
- Keep payment history immutable as much as possible.

---

## Step 7: Create Models

Create models:

```text
App\Models\Loan
App\Models\LoanInstallment
App\Models\LoanPayment
```

Relationships:

```text
Loan belongsTo Member
Loan hasMany LoanInstallments
Loan hasMany LoanPayments

LoanInstallment belongsTo Loan

LoanPayment belongsTo Loan
LoanPayment belongsTo LoanInstallment nullable
LoanPayment belongsTo Member
```

Useful computed helpers:

```text
Loan::nextInstallment()
Loan::isFullyPaid()
Loan::recalculateTotals()
Loan::markCompletedIfPaid()
Loan::overdueInstallments()
```

---

## Step 8: Create Loan Calculation Service

Create service:

```text
App\Services\Loans\LoanScheduleCalculator
```

Responsibility:

```text
Generate reducing-balance repayment schedule.
```

Inputs:

```text
principal_amount
annual_interest_rate
duration_months
first_due_date
repayment_frequency
```

For MVP:

```text
repayment_frequency = monthly
```

Calculation concept:

```text
monthly_rate = annual_interest_rate / 12 / 100
number_of_installments = duration_months

emi = principal * monthly_rate * (1 + monthly_rate)^n / ((1 + monthly_rate)^n - 1)
```

For each installment:

```text
interest_amount = opening_balance * monthly_rate
principal_amount = emi - interest_amount
closing_balance = opening_balance - principal_amount
```

Important:

- Round money values to 2 decimals.
- Adjust the final installment so closing balance becomes zero.
- Return schedule preview before saving.
- Use the same calculator for preview and final saving.

---

## Step 9: Create Loan Payment Service

Create service:

```text
App\Services\Loans\LoanPaymentService
```

Responsibility:

```text
Record payment and update installment/loan balances.
```

Payment application rule:

```text
Apply payment to earliest unpaid installment first.
```

It should support:

```text
exact installment payment
partial payment
advance payment
```

After recording payment:

- Update installment paid amount.
- Update installment remaining amount.
- Mark installment as paid or partially paid.
- Update loan total paid amount.
- Update loan outstanding balance.
- Mark loan as completed if all installments are paid.

---

## Step 10: Create Overdue Update Logic

Create command or scheduled logic:

```text
php artisan loans:update-overdue
```

Responsibility:

```text
Mark unpaid installments as overdue after due date.
Update loan status to overdue if any installment is overdue.
```

Logic:

```text
If due_date < today and remaining_amount > 0:
    installment status = overdue
    loan status = overdue
```

If overdue loan later becomes fully paid:

```text
loan status = active or completed depending on remaining balance
```

---

## Step 11: Create Admin Livewire Pages

Create Livewire components under:

```text
app/Livewire/Admin/Loans/
resources/views/livewire/admin/loans/
```

Suggested components:

```text
LoanDashboard
LoanTable
LoanForm
LoanDetail
RepaymentForm
OverdueLoanTable
LoanHistoryTable
```

Admin routes in:

```text
routes/tenant-web.php
```

Suggested admin URLs:

```text
/admin/loans
/admin/loans/create
/admin/loans/{loan}
/admin/loans/{loan}/repayments/create
/admin/loans/overdue
/admin/loans/history
```

---

## Step 12: Loan Dashboard Page

Dashboard should show:

```text
Total active loans
Total disbursed amount
Total outstanding balance
Total collected this month
Due this week
Overdue loans
Completed loans
```

Also show quick lists:

```text
Upcoming due installments
Recently recorded payments
Overdue members
```

---

## Step 13: Add Loan Page

Admin should enter:

```text
Member
Loan amount
Annual interest rate
Duration in months
Repayment frequency
First due date
Disbursement date
Purpose
Notes
```

The page should show a schedule preview before final save.

Preview should show:

```text
Installment number
Due date
Opening balance
Principal amount
Interest amount
Installment amount
Closing balance
```

After save:

- Create loan.
- Create loan installments.
- Set loan status to active.
- Send optional notification to member.

---

## Step 14: Active Loan List Page

Show columns:

```text
Loan number
Member name
Principal amount
Interest rate
Outstanding balance
Next due date
Next installment amount
Status
Actions
```

Actions:

```text
View
Record repayment
Cancel, optional
```

Filters:

```text
Status
Member
Date range
Overdue only
```

---

## Step 15: Loan Detail Page

Show:

```text
Loan summary
Member information
Repayment schedule
Payment history
Admin notes
```

Important summary:

```text
Principal amount
Total payable
Total paid
Outstanding balance
Next due date
Loan status
```

---

## Step 16: Record Repayment Page

Admin enters:

```text
Amount
Payment date
Payment method
Receipt number/reference
Notes
```

After submit:

```text
LoanPaymentService records payment
Installments update
Loan balance updates
Loan status updates
```

Show success message:

```text
Payment recorded successfully.
```

---

## Step 17: Overdue Loans Page

Show installments/loans where payment is overdue.

Columns:

```text
Member name
Loan number
Due date
Due amount
Days overdue
Phone number
Outstanding balance
Action
```

Main action:

```text
Record repayment
```

---

## Step 18: Notifications from Web Side

Use existing notification system if available.

Send notifications for:

```text
Loan created/disbursed
Installment due after 3 days
Installment due today
Installment overdue after 1 day
Payment received
Loan completed
```

Create scheduled command:

```text
php artisan loans:send-reminders
```

Reminder schedule for MVP:

```text
3 days before due date
On due date
1 day after due date if unpaid
```

Avoid duplicate reminders. Store reminder log if needed.

---

## Step 19: Create Tenant API Endpoints for App

Add endpoints in:

```text
routes/tenant-api.php
```

Controllers under:

```text
app/Http/Controllers/Api/V1/
```

Suggested endpoints:

```text
GET /api/v1/loans
GET /api/v1/loans/{loan}
GET /api/v1/loans/{loan}/installments
GET /api/v1/loans/{loan}/payments
```

Optional later:

```text
POST /api/v1/loans/apply
```

For MVP, app only views loans and receives notifications. Loan application from app can be later.

Important:

- User should only see their own/member-linked loans.
- Use existing API envelope.
- Use `?lang=en|ne` if needed.
- Use Sanctum auth.
- Update API tester docs/seeders if this project requires API registration.

---

## Step 20: API Response Shape

Example loan list response:

```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "loan_number": "LN-0001",
      "principal_amount": "50000.00",
      "annual_interest_rate": "12.00",
      "installment_amount": "5279.10",
      "outstanding_balance": "45000.00",
      "next_due_date": "2026-06-15",
      "next_installment_amount": "5279.10",
      "status": "active"
    }
  ],
  "meta": {},
  "errors": []
}
```

Loan detail should include:

```text
loan summary
repayment schedule
payment history
next due installment
```

---

## Step 21: Web Tests

Add tests for:

```text
loan creation
reducing balance schedule generation
loan payment recording
partial payment
advance payment
overdue detection
loan completion
API: member can view own loans
API: member cannot view other member loan
```

Suggested test areas:

```text
tests/Feature/Admin/Loans/
tests/Feature/Api/V1/Loans/
tests/Unit/Loans/
```

---

# 3. App Implementation Steps

The app side means Flutter mobile app.

Goal:

```text
Member can view their loans, repayment schedule, payment history, and receive loan reminders.
```

The app should not manage admin loan creation. Admin loan creation remains in web tenant admin panel.

---

## Step 1: Understand Existing App Architecture

Inspect existing Flutter structure:

```text
app/lib/core/
app/lib/features/
app/lib/core/api/
app/lib/core/config/
app/lib/core/router/
app/lib/core/theme/
```

Follow existing project patterns:

```text
feature-first structure
repository layer
API client layer
BLoC or existing state management
localization if already used
```

---

## Step 2: Add Loans Feature Folder

Create feature folder:

```text
app/lib/features/loans/
```

Suggested structure:

```text
app/lib/features/loans/
├── data/
│   ├── models/
│   ├── repositories/
│   └── datasources/
├── domain/
│   ├── entities/
│   └── repositories/
└── presentation/
    ├── bloc/
    ├── pages/
    └── widgets/
```

Adjust according to existing app style.

---

## Step 3: Create App Models

Create models for API responses:

```text
LoanModel
LoanInstallmentModel
LoanPaymentModel
```

Loan fields:

```text
id
loan_number
principal_amount
annual_interest_rate
installment_amount
outstanding_balance
next_due_date
next_installment_amount
status
```

Installment fields:

```text
id
installment_number
due_date
opening_balance
principal_amount
interest_amount
installment_amount
paid_amount
remaining_amount
closing_balance
status
```

Payment fields:

```text
id
amount
payment_date
payment_method
receipt_number
reference_number
notes
```

---

## Step 4: Create Loans API Client/Datasource

Create datasource methods:

```text
fetchMyLoans()
fetchLoanDetail(loanId)
fetchLoanInstallments(loanId)
fetchLoanPayments(loanId)
```

API endpoints:

```text
GET /api/v1/loans
GET /api/v1/loans/{loan}
GET /api/v1/loans/{loan}/installments
GET /api/v1/loans/{loan}/payments
```

Use existing authenticated API client.

Make sure tenant base URL is already selected/resolved before calling tenant APIs.

---

## Step 5: Create Loans Repository

Repository should hide API details from UI.

Suggested methods:

```text
Future<List<Loan>> getMyLoans()
Future<LoanDetail> getLoanDetail(int loanId)
Future<List<LoanInstallment>> getInstallments(int loanId)
Future<List<LoanPayment>> getPayments(int loanId)
```

Handle:

```text
loading
success
empty state
error state
unauthenticated state
```

---

## Step 6: Create Loans State Management

Use existing app state pattern.

If app uses BLoC, create:

```text
LoansBloc
LoanDetailBloc
```

Events:

```text
LoadMyLoans
RefreshMyLoans
LoadLoanDetail
LoadLoanInstallments
LoadLoanPayments
```

States:

```text
LoansInitial
LoansLoading
LoansLoaded
LoansEmpty
LoansError
```

For detail:

```text
LoanDetailLoading
LoanDetailLoaded
LoanDetailError
```

---

## Step 7: Add My Loans Page

Create page:

```text
MyLoansPage
```

Purpose:

```text
Show member's active and completed loans.
```

Each loan card should show:

```text
Loan number
Loan amount
Remaining balance
Next due date
Next installment amount
Status
```

Empty state:

```text
You do not have any loans yet.
```

Card tap:

```text
Open loan detail page.
```

---

## Step 8: Add Loan Detail Page

Create page:

```text
LoanDetailPage
```

Sections:

```text
Loan summary
Next payment card
Repayment schedule
Payment history
```

Loan summary should show:

```text
Principal amount
Interest rate
Duration
Installment amount
Total paid
Remaining balance
Status
```

Next payment card should show:

```text
Next due date
Due amount
Days remaining or overdue days
```

---

## Step 9: Add Repayment Schedule UI

Create widget:

```text
LoanInstallmentList
```

Each installment row/card should show:

```text
Installment number
Due date
Principal amount
Interest amount
Total installment amount
Paid amount
Remaining amount
Status
```

Status display:

```text
Upcoming
Due
Paid
Partially Paid
Overdue
```

Highlight overdue items clearly.

---

## Step 10: Add Payment History UI

Create widget:

```text
LoanPaymentHistory
```

Each payment row/card should show:

```text
Payment date
Amount
Payment method
Receipt/reference number
```

Empty state:

```text
No repayments recorded yet.
```

---

## Step 11: Add Navigation Entry

Add Loans entry in member app navigation.

Possible location:

```text
Home Dashboard > My Loans
Profile/Menu > My Loans
Bottom nav if app structure supports it
```

Recommended simple placement:

```text
Member Dashboard card: My Loans
```

Only show if user is logged in.

If module gating data is available, hide when loan module is not enabled for tenant.

---

## Step 12: App Notifications

App should display notifications received from backend.

Notification types:

```text
loan_created
loan_installment_due_soon
loan_installment_due_today
loan_installment_overdue
loan_payment_received
loan_completed
```

When user taps a loan notification:

```text
Open LoanDetailPage for that loan.
```

If deep linking is not ready, open MyLoansPage.

---

## Step 13: App Formatting Rules

Format money as NPR:

```text
NPR 50,000
```

Show dates in existing app date style.

If Nepali date support exists, use project standard.

Support English/Nepali labels if the app already supports localization.

---

## Step 14: App Error and Empty States

Handle:

```text
No loans found
No internet
Session expired
Tenant not selected
API error
Loan not found
```

Do not crash if loan module is disabled.

---

## Step 15: App Testing

Test:

```text
member sees own loans
member sees loan detail
member sees repayment schedule
member sees payment history
empty state works
API error state works
notification opens correct screen
```

---

# 4. Recommended Build Order

Build in this order.

## Phase 1: Web Backend Foundation

```text
1. Create migrations
2. Create models
3. Create calculator service
4. Create payment service
5. Write unit tests for calculation
```

## Phase 2: Web Admin UI

```text
6. Add admin routes
7. Add loan dashboard
8. Add loan create form with schedule preview
9. Add loan list
10. Add loan detail
11. Add repayment recording
12. Add overdue list
```

## Phase 3: Web API for App

```text
13. Add member loan API endpoints
14. Add API resources/transformers if project uses them
15. Add API tests
16. Update API tester docs/seeders if required
```

## Phase 4: Notifications

```text
17. Add reminder command
18. Add due soon / due today / overdue notifications
19. Add payment received notification
20. Add loan completed notification
```

## Phase 5: Flutter App

```text
21. Create loans feature folder
22. Create models
23. Create datasource/API methods
24. Create repository
25. Create BLoC/state management
26. Create My Loans page
27. Create Loan Detail page
28. Create repayment schedule UI
29. Create payment history UI
30. Add navigation
31. Wire notifications to loan screens
```

## Phase 6: Final QA

```text
32. Create loan from tenant admin
33. Verify repayment schedule
34. Login as member in app
35. Verify loan appears in app
36. Record repayment from admin
37. Verify app balance updates
38. Mark overdue and verify overdue screen
39. Verify reminders
40. Verify loan completion
```

---

# 5. Acceptance Criteria

The module is complete for MVP when:

```text
Admin can create a loan for a member.
System calculates reducing-balance repayment schedule.
Admin can view loan list and detail.
Admin can record repayments.
System updates outstanding balance correctly.
System tracks overdue installments.
Member can view own loans in mobile app.
Member can view repayment schedule.
Member can view payment history.
Member receives due reminders.
Loan becomes completed after full payment.
```

---

# 6. Important Do Not Do Yet

Do not build these in MVP:

```text
Collateral
Guarantors
Penalty automation
Online payment gateway
Loan application from app
Multi-level approval
Complex accounting ledger
Loan restructuring
Credit scoring
Legal documents
Write-off accounting
```

These can come after the first version is stable.

---

# 7. Final Instruction for AI Agent

Implement this module carefully in small steps.

Start with backend data structure and calculation service.

Then build tenant admin Livewire pages.

Then expose read-only loan APIs for the mobile app.

Then implement Flutter app screens.

Do not mix superadmin with tenant loan data.

Do not create admin REST APIs.

Use existing project conventions for API envelope, authentication, tenant context, notifications, UI layout, and module gating.
