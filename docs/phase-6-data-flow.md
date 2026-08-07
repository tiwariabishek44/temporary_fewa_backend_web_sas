# Phase 6 — Advanced Features: Data Flow

> The operations layer. Phase 5 made tenants **acquirable** by strangers on the
> internet. Phase 6 makes the resulting fleet **operable** — superadmins can
> step into a tenant to debug it, export its data on demand, retire it cleanly
> after a retention window, see the whole platform at a glance, and decide what
> "starter content" every new tenant ships with.

---

## 1. The big idea

After Phase 5, the platform can grow on its own. But operating the fleet that
results from that growth was still mostly missing. When a customer reports
"my dashboard looks wrong," the only way to investigate was to ask them for
screenshots. When a tenant cancels, there was no way to hand them their data
back. When the retention window expired, no one cleaned up the database. There
was no operator-facing answer to "is the platform healthy?" beyond eyeballing
a tenant list.

Phase 6 closes those five gaps:

| Question | Answer |
|---|---|
| "Why is this customer's screen broken?" | **Impersonation** — superadmin steps into the tenant as their primary admin. |
| "Can we get our data back before we leave?" | **Data export** — on-demand SQL dump + storage ZIP, signed download link. |
| "What happens after a tenant requests deletion?" | **Purge command** — auto-export, drop DB, wipe files, hard-delete record once the retention window elapses. |
| "How is the platform doing?" | **Analytics dashboard** — cross-tenant view of MRR, signups, usage, status mix. |
| "What ships in a new tenant by default?" | **Seed templates** — superadmin-curated lists of seeders that `ProvisionTenantJob` runs at create time. |

```mermaid
flowchart LR
    subgraph Phase5[After Phase 5]
        T1[✅ Self-service signup]
        B1[✅ Billing + dunning]
        M1[✅ Marketing site]
        OPS1[❌ Operate the fleet]
    end

    subgraph Phase6[After Phase 6]
        T2[✅ Self-service signup]
        B2[✅ Billing + dunning]
        M2[✅ Marketing site]
        IMP[✅ Impersonation]
        EXP[✅ Tenant data export]
        PURGE[✅ Retention purge]
        ANA[✅ Cross-tenant analytics]
        TPL[✅ Seed templates]
    end

    Phase5 --> Phase6
```

Phase 6 introduces **no new tenant data**. Three new central tables
(`tenant_exports`, plus columns added to `impersonation_logs`, plus `seed_templates`
which already existed in Phase 1 schema), and one daily scheduled command. No
tenant database is migrated.

---

## 2. The actors

| Actor | Role |
|---|---|
| **Superadmin** | Initiates impersonation, requests exports, edits seed templates, reads analytics. |
| **Tenant admin** | The identity the superadmin "becomes" during impersonation. Banner makes it visible to anyone observing the screen. |
| **Customer** | The person whose tenant is being impersonated, exported, or purged. Often the one who triggered the lifecycle event. |
| **Queue worker** | Runs `ExportTenantJob` (off the request thread, since dumps can take minutes). |
| **Scheduler** | Runs `tenants:purge-expired` daily at 02:30. |
| **Laravel app (central)** | Issues impersonation tokens, signs export download URLs, computes analytics, registers Livewire endpoints for template CRUD. |
| **Laravel app (tenant)** | Validates the impersonation token, logs the superadmin in as the resolved AdminUser, blocks dangerous writes during the session. |

---

## 3. Where new data lives

```mermaid
flowchart TD
    subgraph Central[📦 fewaoms_central]
        TT[tenants]
        IL[impersonation_logs<br/>+ token, expires_at, consumed_at,<br/>target_admin_user_id, return_url,<br/>updated_at, deleted_at]
        TE[tenant_exports — new table]
        ST[seed_templates — existed,<br/>now used]

        subgraph Read[Read-only by analytics]
            P[plans]
            TS[tenant_subscriptions]
            TI[tenant_invoices]
            UR[usage_records]
            SR[signup_requests]
        end
    end

    subgraph Disk[🗂 storage/]
        TX[app/private/tenant_exports/<br/>{tenant}/{export}.zip]
        TFL[tenant{id}/<br/>(read by export, deleted by purge)]
    end

    subgraph TenantDB[📦 tenant DB — read by export & analytics]
        AU[admin_users]
        U[users]
    end

    IL -. fk .-> TT
    TE -. fk .-> TT
    TS -. fk .-> TT
    TI -. fk .-> TT

    TE -. file .-> TX
```

The only foreign-key changes are: `tenant_exports.tenant_id → tenants.id`
(RESTRICT — purge command cleans up explicitly), and `impersonation_logs` gets
new nullable columns plus soft-delete support.

---

## 4. Impersonation — the cross-domain handshake

Impersonation is the trickiest piece because the superadmin lives on
`oms.saas` and the tenant lives on `org1.oms.saas`. Cookies are scoped per
host, so the superadmin's session **cannot reach the tenant** and vice versa.
The handshake threads them with a one-time token.

### 4.1 Step-by-step

```mermaid
sequenceDiagram
    actor SA as Superadmin
    participant Central as oms.saas
    participant DB as central.impersonation_logs
    participant Tenant as org1.oms.saas
    participant TDB as tenant DB

    SA->>Central: POST /superadmin/tenants/org1/impersonate
    Central->>DB: insert {token, expires_at=now+5m, return_url, ip, ua}
    Central-->>SA: 302 → org1.oms.saas/admin/impersonate?token=…

    SA->>Tenant: GET /admin/impersonate?token=…
    Tenant->>DB: SELECT WHERE token=? AND consumed_at IS NULL
    Tenant->>TDB: find primary AdminUser
    Tenant->>DB: stamp consumed_at, started_at, target_admin_user_id, ip, ua
    Tenant->>SA: log in as AdminUser, set session.impersonation = {log_id, …}
    Tenant-->>SA: 302 → /admin (yellow banner now showing)

    Note over SA,Tenant: Operator works inside tenant for as long as needed.<br/>Password change route returns 403. Banner stays visible.

    SA->>Tenant: POST /admin/impersonate/end
    Tenant->>DB: read return_url, then UPDATE ended_at = now
    Tenant->>SA: clear session, logout admin guard
    Tenant-->>SA: 302 → return_url (back to oms.saas)
```

### 4.2 What the token does and doesn't carry

The token is a 64-char random string. It is **not** signed — its only role is
to be unguessable for 5 minutes and one-shot. The actual identity the
superadmin assumes is resolved server-side at consume time:

- The token row in `impersonation_logs` is keyed by tenant id.
- The consumer runs **inside** the tenant DB connection (because tenancy is
  initialized by the subdomain middleware), so the AdminUser lookup is
  naturally scoped.
- The token row stamps `consumed_at` immediately, making reuse impossible.

If the token leaks, an attacker has at most 5 minutes to use it once. After
consumption it is dead.

### 4.3 What the session knows

When a session has `impersonation = { log_id, superadmin_id, tenant_id,
started_at }` set:

- The **banner partial** in the admin layout reads it and renders the yellow
  "Impersonating: X — Return to Superadmin" bar at the top of every page.
- The **`block-during-impersonation` middleware** on the password update route
  short-circuits with `403 IMPERSONATION_FORBIDDEN`.
- The **end-impersonation endpoint** reads `log_id`, stamps `ended_at`,
  reads `return_url` from the log row, and bounces the browser back to the
  same central host the operator started from (so they land back in their
  superadmin session, not on a default fallback).

### 4.4 Audit trail

Every row in `impersonation_logs` ends up with seven facts:

- `superadmin_id` — who did it
- `tenant_id` — into which tenant
- `target_admin_user_id` — as which tenant admin
- `started_at` / `ended_at` — duration
- `ip_address` / `user_agent` — captured both at issue and at consume (the
  consumer values overwrite, since that's the actual session origin)

A row that is `consumed_at IS NULL` and past `expires_at` is a token that
was issued but never used — useful when the operator clicked the button by
accident or got distracted.

---

## 5. Tenant data export — dump + zip + signed link

Export is the simplest of the five subsystems but the highest-value during
churn. It's how a leaving customer gets their data back, and how the purge
command produces a final archival snapshot before destroying things.

### 5.1 What lands in the bundle

```
tenant-{id}-export-{n}.zip
├── db.sql          # mysqldump of the tenant database
├── manifest.json   # tenant id, name, db name, export id, created_at, has_files
└── files.zip       # zipped storage/tenant{id}/ tree (omitted if empty)
```

The bundle is opaque — anyone who can read the ZIP can stand up an offline
copy of the tenant's full state. That's intentional: it's *their* data.

### 5.2 Why two stages (queued)

The dump is shell-out to `mysqldump`. For a small tenant it's a few seconds;
for the projected upper end of the platform (100K members, lots of media)
it can be minutes. Holding an HTTP request thread that long is unacceptable,
so the request creates a **pending row** and dispatches a job:

```mermaid
sequenceDiagram
    actor SA as Superadmin
    participant LW as TenantExportsPanel (Livewire)
    participant DB as central.tenant_exports
    participant Q as Queue
    participant W as Worker
    participant FS as storage/.../tenant_exports/

    SA->>LW: click "Queue export"
    LW->>DB: INSERT row {status: pending, requested_by, reason}
    LW->>Q: dispatch ExportTenantJob(export_id)
    LW-->>SA: flash "Export queued"

    Q->>W: pop job
    W->>DB: UPDATE status: running, started_at
    W->>W: mysqldump → /tenant_exports/{id}/{eid}/db.sql
    W->>W: zip storage/tenant{id}/ → files.zip
    W->>W: write manifest.json
    W->>W: bundle the three into {eid}.zip
    W->>FS: drop intermediate working dir
    W->>DB: UPDATE status: completed, storage_path, size_bytes, expires_at = now+7d

    SA->>LW: refresh page
    LW->>DB: list exports for this tenant
    LW-->>SA: show "Download" button (signed URL)
```

The panel polls the table on every render, so the row's status transitions
become visible to the operator (`pending → running → completed/failed`).

### 5.3 Signed URLs, not direct paths

The bundle lives under `storage/app/private/`, which is **not** web-accessible
on purpose. Downloading it goes through a Laravel route guarded by:

1. `signed` middleware — the URL must carry a valid Laravel signature, which
   only the app can mint, with an expiration baked in.
2. `superadmin` middleware — interactive auth required (defence in depth).
3. The controller itself re-checks `tenant_exports.expires_at`, the file's
   presence on disk, and that the row is `completed`.

The triple check is what produces the four documented response codes:
`200` on success, `410` if the row is expired or pending, `404` if the file
is missing, `403` if the URL signature is bad.

### 5.4 Retention

`expires_at = now + 7 days` is set when the bundle is sealed. Past that point
the URL stops working and the panel shows "Expired." The file itself is not
auto-deleted (no GC job yet) — disk usage is a known follow-up. The bundle
*is* deleted by the purge command when the tenant is fully retired.

---

## 6. Tenant purge — the retention end-of-life

Soft-delete already existed: a superadmin clicks "Schedule deletion" and the
tenant gets `status = pending_deletion`, `deletion_scheduled_at = now+30d`.
The tenant remains accessible during the grace window — the customer can
change their mind. Phase 6 adds the **back half** of that flow: what happens
when the 30 days elapse.

### 6.1 The five steps

```mermaid
sequenceDiagram
    participant Sched as Scheduler (daily 02:30)
    participant Cmd as tenants:purge-expired
    participant DB as central.*
    participant FS as storage/tenant{id}/
    participant Mysql as mysqld
    participant Bundle as exports/{tenant}/

    Sched->>Cmd: trigger
    Cmd->>DB: SELECT * FROM tenants WHERE status = pending_deletion AND deletion_scheduled_at <= now

    loop for each candidate
        Cmd->>Mysql: does tenant DB exist?
        alt exists
            Cmd->>Bundle: generate final export (synchronous, not queued)
        else already gone
            Cmd->>Cmd: skip export (idempotent restart)
        end
        Cmd->>FS: rm -rf storage/tenant{id}/
        Cmd->>Mysql: DROP DATABASE tenant{id}
        Cmd->>DB: DELETE tenant_exports WHERE tenant_id = ?
        Cmd->>FS: delete the bundle files those rows referenced
        Cmd->>DB: DELETE impersonation_logs WHERE tenant_id = ?
        Cmd->>DB: DELETE domains WHERE tenant_id = ?
        Cmd->>DB: DELETE tenants WHERE id = ?  (raw, bypasses Eloquent events)
    end
```

### 6.2 Two design choices worth knowing

**Final export is synchronous.** The purge runs the export *in-process*, not
through the queue. If it were queued, the command might drop the DB while the
job was still trying to dump it. Synchronous keeps the ordering simple: dump
first, drop second.

**The tenant row delete bypasses Eloquent events.** stancl's tenancy package
listens to `TenantDeleted` and tries to drop the database in response. We
already dropped it ourselves — and we want to be tolerant of the case where
a previous failed run already dropped it — so triggering the listener would
just re-throw. Using a raw `DELETE` statement against the tenants table
sidesteps the listener entirely.

### 6.3 Idempotent restart

If the command crashes mid-way through (e.g. operator Ctrl+C'd, or the export
errored), the tenant row is still `pending_deletion` and is picked up by the
next run. The pre-flight `databaseExists()` check skips the export and
DB-drop steps when the DB is already gone, so the second run completes the
remaining cleanup steps (central rows, storage dir, tenant row). The command
is therefore safe to re-run.

### 6.4 Manual escape hatches

The command takes three flags for operator control:

- `--dry-run` — list candidates, change nothing.
- `--force` — skip the interactive confirmation prompt.
- `--skip-export` — purge without producing a final bundle (useful when
  the tenant DB is corrupt or the operator has already exported manually).

---

## 7. Analytics — the operator's situation report

Analytics is read-only. It's the page a superadmin opens when someone asks
"how is the platform doing?" — it answers from `central` tables plus a small
amount of live cross-tenant aggregation.

### 7.1 Four tabs, four questions

| Tab | Question | Source |
|---|---|---|
| Overview | What's the headline? | `tenants`, `tenant_subscriptions`, `plans`, `tenant_invoices` |
| Tenants | How is each tenant doing? | `tenants` + per-tenant live counts from each tenant DB |
| Usage | What's the platform consuming? | `usage_records` (Phase 4) summed across tenants |
| Growth | Are we acquiring tenants? | `signup_requests` (Phase 5) and `tenants.created_at` |

```mermaid
flowchart LR
    subgraph CentralReads[Central — read-only aggregate]
        T[tenants by status]
        S[active subscriptions × plan price → MRR]
        I[invoices by status → revenue + overdue]
        U[usage_records summed by date]
        G[tenants.created_at vs signup_requests.created_at]
    end

    subgraph PerTenant[Per-tenant — runs inside each tenant DB]
        M[count members]
        A[count admins]
    end

    Page[AnalyticsPage Livewire] --> CentralReads
    Page --> PerTenant
    Page --> RangeSel[Range: 7d / 30d / 90d / 6m / 1y]
```

### 7.2 MRR is a derived view

There is no `mrr` column anywhere. The dashboard derives it on every render
from the join of `tenant_subscriptions` (status `active` or `trial`) with
`plans` — yearly subscriptions divide by 12, monthly stay as-is, and the sum
across all rows is the platform's monthly recurring revenue. ARR is just
`MRR × 12`. That keeps the source of truth in one place: changing a plan's
price immediately changes MRR without needing a recompute job.

### 7.3 Per-tenant member count is a known cost

The Tenants tab walks every tenant, switches to its database, and counts
`users` and `admin_users`. That's N round-trips per page load. At today's
fleet size (under 10 tenants) it's fine; at 100 tenants the page will get
slow and we'll need a 5-minute cache. Documented as a follow-up rather
than fixed up-front.

### 7.4 Empty states are expected

`usage_records` won't have data until a SMS or AI call has actually been
recorded; `signup_requests` won't have data until the marketing funnel runs.
Both tabs render empty placeholders rather than blank charts when their
source tables are empty.

---

## 8. Seed templates — what ships in a new tenant

Before Phase 6, the `ProvisionTenantJob` had a hard-coded list of 10 seeders
it ran for every new tenant. That list lived in PHP source and required a
deploy to change. Phase 6 lifts the list into `central.seed_templates` so
operators can curate it from the superadmin UI.

### 8.1 The resolution chain

```mermaid
flowchart TD
    Start[ProvisionTenantJob runs]
    Q1{seedTemplateId<br/>was passed?}
    Lookup[load that template]
    Q2{any template marked<br/>is_default = true?}
    Default[load that template]
    Q3{template config has<br/>seeder list?}
    Use[run those seeders]
    Builtin[run hard-coded<br/>defaultSeederList — 10 seeders]

    Start --> Q1
    Q1 -->|yes| Lookup
    Q1 -->|no| Q2
    Q2 -->|yes| Default
    Q2 -->|no| Builtin
    Lookup --> Q3
    Default --> Q3
    Q3 -->|yes| Use
    Q3 -->|no| Builtin
```

The fallback to the built-in list means existing call sites that don't pass
a template id keep working unchanged. Operators can ignore the feature entirely
and provisioning behaves like before.

### 8.2 Where the picker shows up

The tenant create form gets a "Seed Template" dropdown (only on create — not
on edit). It lists every template in `seed_templates` with the default one
marked. "Default (built-in)" is the first option, meaning "use the platform
default chain." When the form posts, the chosen `seed_template_id` is passed
to `ProvisionTenantJob::dispatch()`.

### 8.3 The catalog is filtered by `class_exists`

A template's config stores fully-qualified seeder class names. When the job
resolves the list, it filters with `class_exists()` — so a template that
references a seeder that has since been deleted from the codebase silently
skips that entry rather than failing provisioning. This lets templates carry
optional seeders (`MembershipTypeSeeder`, etc.) that may or may not be present
in a given build.

### 8.4 Default-template constraint

Only one template can be `is_default = true`. Both the form and the table's
"Make default" action enforce this by demoting all other rows in the same
write — so the constraint is a query convention, not a database constraint.
Deleting the default template is blocked at the UI layer (operator must
promote another first).

---

## 9. What Phase 6 didn't change

Worth being explicit about, since Phase 6 *touches* a lot but doesn't *redesign*
much:

- **No tenant migrations.** Every Phase 6 table is in `central`.
- **No new tenant routes** beyond `/admin/impersonate` (consume) and
  `/admin/impersonate/end`. The admin panel itself is untouched.
- **No new domain rules.** Tenants resolve by subdomain exactly as before;
  the impersonation handshake just hops between the central and tenant
  cookie scopes via a redirect.
- **No new auth guards.** The impersonation session reuses the existing
  `admin` guard inside the tenant DB; the superadmin's own `superadmin`
  session on the central host stays untouched in their browser.
- **No new billing logic.** Analytics reads from existing Phase 4 tables;
  it does not write to them. Purge cleans up subscriptions/invoices via the
  existing `CASCADE` foreign keys.

---

## 10. The Phase 6 promise, restated

After Phase 6 the platform answers, for any tenant:

- "Can I see what they see?" → yes, in five clicks, audited end-to-end.
- "Can I give them their data?" → yes, queued, signed download, 7-day TTL.
- "Did the retention window run?" → yes, automatically at 02:30 daily.
- "Is the fleet healthy?" → yes, in one screen.
- "What's our blank-slate?" → editable, per-template, without a deploy.

That closes out the operate-the-fleet gap that Phase 5 left behind.
