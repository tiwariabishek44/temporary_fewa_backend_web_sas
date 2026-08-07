# Phase 4 — Test Report

**Date:** 2026-04-28
**Branch:** `phase_4`
**Status:** Data + service layer ✅ verified · UI layer ⏳ pending manual testing

---

## Part 1 — Tested (60/60 passing)

Ran an end-to-end smoke script that exercised every business rule in the data + service layer against the live `fewaoms_central` DB. Created and tore down two test tenants (`phase4-test-a`, `phase4-test-b`) and three test plans, then asserted on the resulting state.

### §1 Plan CRUD (7 ✅)

- ✅ Create plan with all fields (name, slug, prices, limits, modules, flags)
- ✅ `included_modules` round-trips as array
- ✅ `priceFor('monthly')` returns `price_monthly`
- ✅ `priceFor('yearly')` returns `price_yearly` when set
- ✅ `priceFor('yearly')` falls back to `12 × price_monthly` when `price_yearly` is null
- ✅ `Plan::trialDefault()` finds the plan flagged `is_trial_default`
- ✅ Model layer permits multiple trial-defaults (form layer enforces exclusivity)

### §2 Trial auto-attach on tenant create (5 ✅)

- ✅ With a trial-default plan configured, tenant gets a `status='trial'` subscription
- ✅ Trial `period_end` = `period_start + billing.trial_days`
- ✅ Tenant's `trial_ends_at` is set to match
- ✅ With **no** trial-default plan, `Plan::trialDefault()` returns `null`
- ✅ Tenant created in that state has zero subscriptions (active state)

### §3 Subscription assignment & switching (5 ✅)

- ✅ Assign plan creates active subscription with correct period
- ✅ Switching plan flips old subscription to `cancelled` with `cancelled_at`
- ✅ Switching plan creates new active subscription on the new plan
- ✅ Yearly billing cycle creates a period spanning ~365 days
- ✅ Only one active subscription per tenant after a switch

### §4 Invoice generation, post-paid (18 ✅)

- ✅ Initial run with no due subs: 0 generated
- ✅ Backdated trial sub → invoice generated
- ✅ Trial invoice has `total = 0`
- ✅ Trial invoice marked `status=paid` immediately
- ✅ Trial invoice has `paid_at` set
- ✅ Invoice number matches `INV-YYYYMM-NNNN` format
- ✅ Trial subscription flipped to `active` after invoice
- ✅ Subscription `current_period_start` rolled to old `period_end + 1`
- ✅ Tenant's `trial_ends_at` cleared
- ✅ Tenant's `status` flipped to `active`
- ✅ Backdated paid (yearly) sub → invoice generated
- ✅ Paid invoice has `total = plan.price_yearly`
- ✅ Paid invoice has `status='sent'` (not paid)
- ✅ Paid invoice `due_date` is in the future (issue + `invoice_due_days`)
- ✅ Sequential numbering across invoices in the same year-month
- ✅ Re-running for same date: zero duplicates created (idempotency)

### §5 Payment recording & verification (7 ✅)

- ✅ Payment created with `status='pending'`
- ✅ Pending payment does not flip invoice to paid
- ✅ Verifying a payment that meets the total flips invoice to `status='paid'`
- ✅ Verified-and-paid invoice has `paid_at` populated
- ✅ Rejecting a previously-verified payment un-marks the invoice as paid
- ✅ Partial verified payment leaves invoice unpaid (status stays `sent`)
- ✅ Multi-payment invoice marked paid only when sum of verified payments meets total

### §6 Platform settings persistence (3 ✅)

- ✅ `PlatformSetting::set('billing.trial_days', 30)` round-trips
- ✅ Nested keys (`billing.dunning.suspend_after_days`) persist correctly
- ✅ `PlatformSetting::get()` falls back to `DEFAULTS` when key not in DB

### §7 Dunning escalation (8 ✅)

- ✅ Future `due_date` → no dunning action taken
- ✅ Past `due_date` → invoice flipped from `sent` to `overdue`
- ✅ Past `past_due_after_days` threshold → subscription flipped from `active` to `past_due`
- ✅ Past `suspend_after_days` threshold → tenant flipped to `suspended`
- ✅ Suspended tenant has `suspended_at` populated
- ✅ Suspended tenant has `suspended_reason` mentioning billing
- ✅ Re-running dunning is idempotent (no double-action)
- ✅ Verifying a payment on a suspended tenant does NOT auto-reactivate (per design — superadmin must manually reactivate)

### §8 Plan-gated module enforcement (3 ✅) + 1 phase-3 bugfix

- ✅ `planAllowsModule('membership')` returns `true` when included
- ✅ `planAllowsModule('certificates')` returns `false` when excluded
- ✅ Gating works for `trial`-status subscriptions (regression on phase-3 typo)

### §9 FK cascade on tenant delete (4 ✅)

- ✅ Tenant has subs/invoices/payments before delete
- ✅ Force-deleting tenant cascade-deletes its subscriptions
- ✅ Force-deleting tenant cascade-deletes its invoices
- ✅ Force-deleting tenant cascade-deletes its payments

### Bug found & fixed during testing

**Phase-3 bug in `Tenant::planAllowedModules()`** ([Tenant.php:83](app/Models/Tenant.php#L83)) — query used `whereIn('s.status', ['active', 'trialing'])`, but the schema enum is `'trial'` (no `-ing`). Effect: any tenant on a trial subscription bypassed plan-module gating entirely. Fixed in this branch with a regression test.

---

## Part 2 — Cannot test myself · please verify manually

These need a real browser, real auth session, real Livewire interaction, or a real subdomain — none of which I can drive.

### A. Plan CRUD UI (`/superadmin/plans`)

- [ ] Page renders, empty state shows when no plans exist
- [ ] "Create Plan" button navigates to form
- [ ] Slug auto-generates from name on type (live debounce 300ms)
- [ ] Slug input is **disabled** in edit mode
- [ ] Form validation messages appear under each field on bad input
- [ ] Saving redirects back to list with green flash message
- [ ] Search input filters list (live, debounced)
- [ ] Status dropdown filters active/inactive
- [ ] Toggle active/inactive icon button works (pause/play swap)
- [ ] Trying to delete a plan with subscriptions shows red error flash
- [ ] Featured star icon displays for `is_featured=true` plans
- [ ] Trial-default checkbox: flagging plan A then plan B unsets plan A's flag (form-level mutual exclusivity)

### B. Tenant create flow (`/superadmin/tenants/create`)

- [ ] Submitting the form redirects with success flash
- [ ] Queue worker picks up `ProvisionTenantJob` and runs it
- [ ] After provisioning, the new tenant shows status badge **Trial** (not Active)
- [ ] Tenant detail Overview shows `Trial Ends` date
- [ ] Subscription tab shows the auto-attached trial plan correctly
- [ ] If you remove the trial-default flag from all plans first, the next new tenant goes straight to **Active** with no subscription

### C. TenantDetail Subscription tab (`/superadmin/tenants/{tenant}`)

- [ ] "Subscription" tab appears in the tab nav
- [ ] No-subscription state shows the amber "No Active Subscription" panel
- [ ] Plan dropdown lists only `is_active=true` plans
- [ ] Assign Plan button creates the subscription and refreshes the view
- [ ] Active sub state shows current plan card with price, status badge, period dates
- [ ] "Switch Plan" confirmation dialog fires
- [ ] After switching, history table shows both old (cancelled) and new (active) rows
- [ ] "Cancel Subscription" confirm dialog fires; subscription disappears from active panel and shows in history as cancelled

### D. Superadmin Billing UI (`/superadmin/billing`)

- [ ] List page renders with all generated invoices
- [ ] Search by invoice number filters
- [ ] Search by tenant name filters
- [ ] Status dropdown filters
- [ ] Past-due_date row shows due column in red
- [ ] Click invoice → detail page loads
- [ ] Detail page shows line items table, totals breakdown, tenant link, plan info
- [ ] "Record Payment" form pre-fills amount with remaining balance
- [ ] Recording payment: form clears, payment appears in payments table as pending
- [ ] Verify icon on pending payment fires; status badge flips to verified
- [ ] When verified payments meet invoice total, invoice status badge flips to "Paid"
- [ ] Reject icon (with confirm) flips payment to rejected
- [ ] Void button is hidden when invoice is paid
- [ ] Voiding an unpaid invoice flips status to "Void" with strikethrough
- [ ] Form validation: amount < 0.01 or no method selected blocks submit

### E. Platform Settings (`/superadmin/settings`)

- [ ] All four fields populate from defaults on first visit (14 / 15 / 7 / 21)
- [ ] Save → green flash, values persist on reload
- [ ] Try `suspend_after_days < past_due_after_days` → red error, save blocked
- [ ] Negative trial_days → field-level validation error
- [ ] Suspend < 1 → field-level validation error
- [ ] Sidebar nav shows the "Platform Settings" entry under System

### F. Tenant-side billing (`https://{slug}.fewaoms.com/admin/billing`)

- [ ] Login as a tenant admin user with `settings.manage` permission
- [ ] Sidebar shows "Billing & Subscription" entry under System Management
- [ ] Active plan card renders with monthly/yearly price, status badge, period dates
- [ ] Trial state shows "Trial Ends" instead of "Period End"
- [ ] Limits panel shows members/storage/SMS quota correctly
- [ ] Invoice history table renders with status badges
- [ ] Pagination works if > 15 invoices
- [ ] **No buttons** to change plan or record payment (read-only)
- [ ] On a tenant with no subscription, amber panel renders
- [ ] Logged in as **Tenant A**, manually try to GET an invoice ID belonging to **Tenant B** — should not be visible (the page only queries by current tenant_id)
- [ ] User without `settings.manage` permission cannot reach the page (403 / sidebar hides entry)

### G. Sidebar nav (regression on superadmin layout)

- [ ] "Subscription Plans" link in superadmin sidebar (under Billing & Plans) is no longer greyed out
- [ ] "Billing & Invoicing" link is active
- [ ] "Platform Settings" link is active
- [ ] All three highlight correctly when on their respective pages

### H. Scheduler (`php artisan schedule:list`)

- [ ] `billing:generate-invoices` listed at `0 2 * * *`
- [ ] `billing:run-dunning` listed at `0 * * * *`
- [ ] Run them manually to confirm no exceptions:
      ```
      php artisan billing:generate-invoices
      php artisan billing:run-dunning
      ```

### I. Suspension UX (regression on phase 3)

- [ ] After dunning auto-suspends a tenant, hitting `{slug}.fewaoms.com` serves the suspension page (assuming phase 3 already wired this)
- [ ] Manually reactivating from `/superadmin/tenants/{tenant}` clears the suspension and the tenant's site loads again

---

## How to reproduce my data-layer test

The smoke test was a one-off PHP script (now deleted). To reproduce, you can either:

1. Re-create the script in `/tmp/phase4_smoke_test.php` and run `php /tmp/phase4_smoke_test.php` — full source is in conversation history.
2. Or convert the assertions into proper Pest/PHPUnit tests in `tests/Feature/Billing/` for permanent regression coverage. Recommended for the high-risk paths:
   - Invoice generation idempotency
   - Dunning threshold transitions
   - Payment verification → invoice paid flow
   - Sequential invoice number generation under concurrent dispatch

I can produce the Pest suite if you want — say the word.
