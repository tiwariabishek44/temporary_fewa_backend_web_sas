# Phase 4 — Billing & Subscriptions: Data Flow

> What data moves where when a tenant is born, billed, paid, or suspended.
> No code. Just data, actors, and the boundaries between cycles.

---

## 1. The big idea

Phase 1 isolated the **database**. Phase 2 made tenants **creatable**. Phase 3 isolated **everything else** (files, queues, cache, sessions, modules, branding). Phase 4 turns those tenants into a **billing relationship**: each tenant subscribes to a plan, accumulates a billing cycle, gets invoiced, has its payment recorded, and falls into dunning if the invoice goes unpaid.

After Phase 4, every active tenant has a clear answer to four questions:

1. **What plan are they on?** → `central.tenant_subscriptions`
2. **What do they owe?** → `central.tenant_invoices`
3. **What did they pay?** → `central.tenant_payments`
4. **What state is their account in?** → `tenants.status` (active / trial / suspended) + `tenant_subscriptions.status`

```mermaid
flowchart LR
    subgraph Phase3[After Phase 3]
        T1[✅ DB isolated]
        F1[✅ Files isolated]
        Q1[✅ Jobs tenant-aware]
        M1[✅ Modules per-tenant]
        B1[❌ No billing]
        S1[❌ No invoices]
        D1[❌ No dunning]
    end

    subgraph Phase4[After Phase 4]
        T2[✅ DB isolated]
        P2[✅ Plan catalog]
        SU2[✅ Subscription per tenant]
        I2[✅ Invoices per period]
        PA2[✅ Payments + verification]
        D2[✅ Dunning + auto-suspend]
        TS2[✅ Tenant sees own bills]
    end

    Phase3 --> Phase4
```

Crucially, **all billing data lives in central**. The tenant DB is untouched by Phase 4 — billing is a platform concern, not a tenant-app concern.

---

## 2. The five actors

| Actor | Role |
|---|---|
| **Superadmin** | Creates plans, manages tenants, verifies payments, tunes thresholds |
| **Tenant admin** | Sees their own plan + invoice history (read-only) on `acme.fewaoms.com/admin/billing` |
| **Laravel app (central)** | Serves both superadmin UI and tenant request lifecycle |
| **Scheduler** | Two cron-driven commands: `billing:generate-invoices` (daily) and `billing:run-dunning` (hourly) |
| **Queue worker** | Runs `ProvisionTenantJob`, which now also attaches a trial subscription |

---

## 3. Where each kind of data lives — the master map

```mermaid
flowchart TD
    subgraph Central[📦 fewaoms_central]
        TT[tenants]
        TD[domains]
        SU[superadmin_users]

        subgraph Billing[Billing tables — new in Phase 4]
            P[plans]
            TS[tenant_subscriptions]
            TI[tenant_invoices]
            TP[tenant_payments]
            UR[usage_records<br/>·written in 4b·]
            PS[platform_settings]
        end
    end

    subgraph TenantA[🏢 tenantacme]
        UA[users, members, etc.]
    end

    P -->|plan_id| TS
    TT -->|tenant_id| TS
    TS -->|subscription_id| TI
    TT -->|tenant_id| TI
    TI -->|invoice_id| TP
    TT -->|tenant_id| TP
    TT -->|tenant_id| UR
    SU -->|verified_by| TP
    SU -->|updated_by| PS

    classDef central fill:#dbeafe,stroke:#2563eb
    classDef billing fill:#fef3c7,stroke:#d97706
    classDef tenant fill:#dcfce7,stroke:#16a34a

    class TT,TD,SU central
    class P,TS,TI,TP,UR,PS billing
    class UA tenant
```

**Color key:**
- 🔵 Blue = central (existing in earlier phases)
- 🟡 Yellow = billing tables (new in Phase 4)
- 🟢 Green = tenant DB (untouched)

`usage_records` exists schema-wise but is not yet written to — that lands in Phase 4b alongside SMS/AI/storage instrumentation. The table is in the diagram so the wiring is visible.

---

## 4. The lifecycle of a paying tenant

A tenant goes through **four states** in Phase 4. Each transition is driven by a specific data event.

```mermaid
stateDiagram-v2
    [*] --> Trial: Tenant created<br/>(ProvisionTenantJob attaches<br/>trial subscription)
    Trial --> Active: Trial period ends<br/>→ first invoice issued<br/>→ subscription.status = active
    Active --> Active: Each period end<br/>→ new invoice issued<br/>→ period rolls forward
    Active --> PastDue: Invoice unpaid<br/>past dunning threshold
    PastDue --> Active: Payment verified<br/>→ invoice marked paid
    PastDue --> Suspended: Suspend threshold lapses<br/>→ tenants.status = suspended
    Suspended --> Active: Superadmin reactivates<br/>(after payment)
    Suspended --> [*]: Superadmin requests deletion
```

| Transition | Data trigger | Who fires it |
|---|---|---|
| `[*] → Trial` | `ProvisionTenantJob` finishes & finds a plan with `is_trial_default=true` | Queue worker |
| `Trial → Active` | `billing:generate-invoices` sees a trial period_end ≤ today | Scheduler |
| `Active → Active` (renewal) | Same command rolls period forward and issues next invoice | Scheduler |
| `Active → Past Due` | `billing:run-dunning` finds unpaid invoice past `past_due_after_days` | Scheduler |
| `Past Due → Suspended` | Same command, threshold `suspend_after_days` lapses | Scheduler |
| `Suspended → Active` | Superadmin reactivates from tenant detail page | Superadmin UI |

---

## 5. Tenant creation — what happens differently in Phase 4

Phase 2 already builds a tenant; Phase 4 *adds one step* at the end.

```mermaid
sequenceDiagram
    autonumber
    participant SA as Superadmin
    participant App as Laravel App
    participant C as central DB
    participant W as Queue Worker
    participant T as tenantacme DB

    SA->>App: POST tenant create form
    App->>C: INSERT tenants row (status='trial')
    App->>T: CREATE DATABASE tenantacme
    App->>T: run migrations
    App->>C: INSERT domains row
    App->>App: dispatch ProvisionTenantJob
    App-->>SA: form returns success

    rect rgb(254, 243, 199)
    Note over W,C: New in Phase 4
    W->>T: seed roles, settings, etc.
    W->>T: create initial admin
    W->>C: SELECT plans WHERE is_trial_default=true
    alt Trial plan exists
        W->>C: INSERT tenant_subscriptions<br/>(status='trial', period = +trial_days)
        W->>C: UPDATE tenants SET status='trial',<br/>trial_ends_at=...
    else No trial plan configured
        W->>C: UPDATE tenants SET status='active'
    end
    end
```

**Settings consulted:**
- `billing.trial_days` (default 14) — from `platform_settings`

If no plan is flagged as `is_trial_default`, the tenant is created in `active` state with **no subscription** — superadmin must assign a plan manually from the tenant's Subscription tab.

---

## 6. The post-paid invoice cycle

Phase 4 uses **post-paid** billing: tenants are invoiced **at the end** of the period for the period that just closed. This means invoices reflect actual usage (in 4b when usage tracking lands) rather than estimated upfront charges.

```mermaid
sequenceDiagram
    autonumber
    participant CRON as Scheduler<br/>(daily 02:00)
    participant CMD as billing:generate-invoices
    participant SVC as InvoiceGenerationService
    participant C as central DB

    CRON->>CMD: dispatch
    CMD->>SVC: run(today)
    SVC->>C: SELECT subscriptions<br/>WHERE status IN (active, trial)<br/>AND current_period_end <= today
    loop for each subscription
        SVC->>C: SELECT existing invoice<br/>(idempotency check)
        alt already invoiced for this period
            SVC->>C: roll period forward
        else not yet invoiced
            SVC->>C: BEGIN TRANSACTION
            SVC->>C: INSERT tenant_invoices<br/>(period, total, due_date, status='sent')
            SVC->>C: UPDATE subscription<br/>period_start = old period_end + 1<br/>period_end = + cycle
            alt subscription was 'trial'
                SVC->>C: UPDATE subscription status='active'
                SVC->>C: UPDATE tenants status='active',<br/>trial_ends_at=null
            end
            SVC->>C: COMMIT
        end
    end
```

### Anatomy of an invoice

```
tenant_invoices row
├── invoice_number      INV-202604-0001   (sequential per year-month)
├── tenant_id           acme
├── subscription_id     42
├── period_start        2026-04-01
├── period_end          2026-04-30
├── subtotal            5000.00            ← plan price for cycle
├── usage_charges       0.00               ← Phase 4b
├── tax                 0.00
├── total               5000.00
├── currency            NPR
├── status              sent               ← or 'paid' for $0 trials
├── due_date            2026-05-15         ← issue + invoice_due_days
├── line_items          [{description, qty, unit_price, amount}]
└── notes               null
```

### Idempotency

If the worker runs twice for the same date, the second run is a no-op: it finds an existing invoice for the same `(tenant_id, subscription_id, period_start, period_end)` tuple and just rolls the period forward without inserting a duplicate.

### Trial closure

A trial period closes the same way a paid period closes — except the invoice total is `0.00` and gets marked `paid` immediately, the subscription flips from `trial → active`, and `tenants.trial_ends_at` is cleared.

---

## 7. Payment recording & verification

All payments today are **manual** (slip uploads, bank transfers, cash). No payment gateway integration in this phase.

```mermaid
flowchart TD
    A[Tenant pays via bank/eSewa/etc.<br/>off-platform]
    A --> B[Tenant emails superadmin<br/>with transaction reference]
    B --> C[Superadmin opens<br/>/superadmin/billing/{invoice}]
    C --> D[Records payment:<br/>amount, method, ref, notes]
    D --> E[INSERT tenant_payments<br/>status='pending']
    E --> F{Verify?}
    F -- yes --> G[UPDATE status='verified',<br/>verified_by, verified_at]
    F -- reject --> H[UPDATE status='rejected']
    G --> I{Sum verified ≥ invoice.total?}
    I -- yes --> J[UPDATE invoice status='paid',<br/>paid_at=now]
    I -- no --> K[Invoice stays open;<br/>partial payments allowed]
```

### Multi-payment invoices

A single invoice can have **multiple payments** — partial slips, eSewa + bank transfer combinations, etc. The invoice is only marked `paid` once the **sum of verified payments** meets or exceeds `invoice.total`.

### Reversibility

Verification is reversible: a superadmin can flip a verified payment back to rejected (e.g., bounced cheque). The invoice's `paid` flag is recomputed from the sum of currently-verified payments on every payment state change.

---

## 8. The dunning escalation — three thresholds

Dunning runs **hourly** (configurable in `routes/console.php`). It walks unpaid invoices and applies escalating consequences as days past the due date pile up.

```mermaid
flowchart LR
    subgraph timeline[Days past due_date]
        T0[Day 0:<br/>due_date hit]
        T1[Day 1+:<br/>invoice → overdue]
        T2[Day past_due_after:<br/>subscription → past_due]
        T3[Day suspend_after:<br/>tenant → suspended]
    end

    T0 --> T1
    T1 --> T2
    T2 --> T3

    classDef red fill:#fee2e2,stroke:#dc2626
    classDef amber fill:#fef3c7,stroke:#d97706
    classDef gray fill:#f3f4f6,stroke:#6b7280
    class T0 gray
    class T1,T2 amber
    class T3 red
```

### What each threshold means in practice

| Threshold | Default | What changes | Visible to tenant? |
|---|---|---|---|
| Day 0 (due_date) | — | Nothing automatic; invoice still `sent` | Tenant sees due date on billing page |
| Day 1+ past due | — | Invoice flips to `overdue` | Tenant sees red "overdue" badge |
| `past_due_after_days` | 7 | Subscription flips to `past_due` (visible on superadmin tenant detail) | No direct tenant impact yet |
| `suspend_after_days` | 21 | `tenants.status = suspended` — tenant request lifecycle now serves the suspension page | **Yes — tenant locked out** |

### Settings consulted

| Setting | Default | Source |
|---|---|---|
| `billing.dunning.past_due_after_days` | 7 | `platform_settings` |
| `billing.dunning.suspend_after_days` | 21 | `platform_settings` |

Editable at `/superadmin/settings`. The settings page enforces `suspend ≥ past_due` so you can't accidentally configure escalation in the wrong order.

### Recovery

When a verified payment closes the outstanding invoice, the **dunning command does not auto-reactivate** suspended tenants. Reactivation is an explicit superadmin action from the tenant detail page — this is by design so the superadmin can confirm the payment cleared before lifting the suspension.

---

## 9. Plan changes mid-cycle — what we don't (yet) do

Phase 4 keeps plan changes **simple**: when a superadmin assigns a new plan to a tenant, the **old subscription is cancelled** and a **new subscription begins today** with a fresh period.

```mermaid
flowchart LR
    A[Superadmin clicks<br/>'Switch Plan']
    A --> B[Cancel old subscription:<br/>status='cancelled',<br/>cancelled_at=now]
    B --> C[Create new subscription:<br/>status='active',<br/>period_start=today,<br/>period_end=+cycle]
```

**No proration.** No partial-period refunds. No daily metering. The tenant is invoiced for the closed period of the *old* plan once (if any period had closed), and then starts fresh on the *new* plan.

This is a deliberate Phase 4 simplification. Proration belongs in Phase 4b alongside usage-based overages.

---

## 10. Read paths — who reads what

| Surface | Reads | Where |
|---|---|---|
| Superadmin tenant detail (Subscription tab) | Tenant's subscriptions + plan | `central.tenant_subscriptions ⨝ plans` |
| Superadmin billing list | All invoices | `central.tenant_invoices ⨝ tenants ⨝ subscriptions ⨝ plans` |
| Superadmin invoice detail | One invoice + its payments | `central.tenant_invoices` + `central.tenant_payments` |
| Superadmin platform settings | All billing thresholds | `central.platform_settings` |
| Tenant admin billing page | Their own active subscription + invoice history | `central.tenant_subscriptions WHERE tenant_id = current` + `central.tenant_invoices WHERE tenant_id = current` |
| `Tenant::planAllowsModule()` (every request) | Tenant's active plan's `included_modules` | `central.tenant_subscriptions ⨝ plans` |

The tenant admin billing page deserves a callout: it runs **inside tenant request context** (i.e., on `acme.fewaoms.com`), but the models target the `central` connection explicitly (`protected $connection = 'central'`), so they query central regardless of what tenant DB is currently active.

---

## 11. Settings reference

All admin-tunable knobs live in `central.platform_settings` and are edited at `/superadmin/settings`.

| Key | Default | What it controls |
|---|---|---|
| `billing.trial_days` | 14 | Length of the auto-attached trial subscription |
| `billing.invoice_due_days` | 15 | Days from invoice issue to its due_date |
| `billing.dunning.past_due_after_days` | 7 | Days past due_date before subscription → past_due |
| `billing.dunning.suspend_after_days` | 21 | Days past due_date before tenant → suspended |

`PlatformSetting::get($key)` falls back to a hard-coded `DEFAULTS` table on the model so callers don't need to handle nulls.

---

## 12. The "billing guarantee" — what Phase 4 promises

After Phase 4, you should be able to answer **yes** to all of these:

| Question | Why it matters |
|---|---|
| Can I list every invoice a tenant has ever received? | All invoices live in `central.tenant_invoices`, indexed by `tenant_id` |
| If a payment is recorded but never verified, will the invoice ever be marked paid? | No — `paid_at` is only set when verified payments meet/exceed total |
| If the scheduler crashes for 3 days, will it double-bill anyone when it catches up? | No — invoice generation is idempotent on `(tenant_id, subscription_id, period)` |
| If I change the trial length, do existing trials extend automatically? | No — settings only affect new trials. Existing trial period_end is locked when the subscription is created |
| Can a tenant manually trigger their own plan change? | No — plan changes are superadmin-only. Tenants see their plan but cannot change it |
| If a tenant pays after auto-suspension, do they regain access automatically? | No — superadmin must manually reactivate from the tenant detail page |
| Can two tenants ever share an invoice number? | No — `INV-YYYYMM-NNNN` is sequential, generated under `SELECT FOR UPDATE` |

---

## 13. What Phase 4 does **not** do

To keep the boundary clear:

- ❌ No payment gateway integration (manual recording only)
- ❌ No usage-based metering or overage charges (that's 4b — schema is in place, instrumentation isn't)
- ❌ No proration on plan changes
- ❌ No invoice PDF generation (4b — admin currently sees on-screen breakdown)
- ❌ No dunning email reminders (4b)
- ❌ No tenant-side "request plan upgrade" flow
- ❌ No marketing/landing site (Phase 5)
- ❌ No impersonation or data export (Phase 6)

---

## 14. Cheat sheet

| Question | Answer |
|---|---|
| Where do plans live? | `central.plans` |
| Where do subscriptions live? | `central.tenant_subscriptions` (one active per tenant) |
| How are tenants billed? | Post-paid: invoice issued the day **after** the billing period ends |
| What kicks invoice generation? | `php artisan billing:generate-invoices`, scheduled daily at 02:00 |
| What kicks dunning? | `php artisan billing:run-dunning`, scheduled hourly |
| Where do payment records live? | `central.tenant_payments`, linked to one invoice |
| Who can verify payments? | Any superadmin with access to the invoice detail page |
| Is verification reversible? | Yes — flipping a verified payment to rejected un-marks the invoice as paid |
| Where are dunning thresholds set? | `/superadmin/settings`, stored in `central.platform_settings` |
| What happens to a suspended tenant's data? | Nothing — DB and files stay intact; only the request lifecycle blocks access |
| Can the tenant admin pay through the UI? | Not in Phase 4 — they see "contact platform support" at the bottom of the billing page |
