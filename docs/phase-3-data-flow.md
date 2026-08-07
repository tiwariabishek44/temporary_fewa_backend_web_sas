# Phase 3 — Tenant Isolation: Data Flow

> What gets isolated per tenant and where each kind of data ends up living.
> No code. Just data, actors, and the boundaries between tenants.

---

## 1. The big idea

Phase 1 isolated the **database**. Phase 2 made tenants **creatable**. Phase 3 isolates **everything else** — files, queue jobs, cache, sessions, modules, branding — so that *no piece of tenant data can leak into another tenant*.

After Phase 3, every kind of data has a clear home: either central, or scoped to one specific tenant.

```mermaid
flowchart LR
    subgraph Phase1[After Phase 1]
        DB1[✅ DB isolated]
        F1[❌ Files shared]
        C1[❌ Cache shared]
        Q1[❌ Jobs context-less]
        S1[❌ Sessions ?]
        M1[❌ Modules global]
        B1[❌ Branding global]
    end

    subgraph Phase3[After Phase 3]
        DB2[✅ DB isolated]
        F2[✅ Files isolated]
        C2[✅ Cache isolated]
        Q2[✅ Jobs tenant-aware]
        S2[✅ Sessions isolated]
        M2[✅ Modules per-tenant]
        B2[✅ Branding per-tenant]
    end

    Phase1 --> Phase3
```

---

## 2. The five fronts of isolation

Phase 3 has five separate concerns. Each one is about **one type of data** that previously had no notion of "which tenant does this belong to."

| # | Front | What used to be shared | What becomes isolated |
|---|---|---|---|
| 3.1 | **File storage** | All uploads in one folder | Each tenant's uploads in its own subfolder |
| 3.2 | **Queue jobs** | Job runs without tenant context | Job remembers which tenant queued it |
| 3.3 | **Cache & sessions** | One cache pool, one session table | Cache keys prefixed per tenant; sessions live in tenant DB |
| 3.4 | **Module toggles** | Modules enabled globally | Each tenant's plan + admin choice decides |
| 3.5 | **Branding** | One look-and-feel | Each tenant has its own logo, colors, theme |

---

## 3. File storage — where uploads live

### Before Phase 3

```
storage/app/private/
  ├── documents/         ← all tenants' docs mixed together
  ├── certificates/
  ├── member-photos/
  └── invoices/
```

A document uploaded by tenant `acme` and one uploaded by tenant `beta` end up **in the same folder**. Filename collisions are possible. There's no way to delete "all of acme's files" without scanning every folder.

### After Phase 3

```
storage/app/private/
  ├── tenant_org1/
  │   ├── documents/
  │   ├── certificates/
  │   ├── member-photos/
  │   └── invoices/
  ├── tenant_acme/
  │   ├── documents/
  │   └── ...
  └── tenant_beta/
      └── ...
```

Each tenant's files live under their own `tenant_{id}/` prefix. The prefix is **automatically applied** at the framework level — application code still asks for `documents/foo.pdf`, but the filesystem reads/writes `tenant_acme/documents/foo.pdf`.

### Data flow at upload time

```mermaid
flowchart LR
    User[👤 User on acme.fewaoms.com] -->|uploads file| App[Laravel App]
    App -->|"asks for: documents/foo.pdf"| FS[Storage layer]
    FS -->|tenant context = acme| Prefix[Auto-prefix:<br/>tenant_acme/documents/foo.pdf]
    Prefix -->|writes to disk| Disk[storage/app/private/<br/>tenant_acme/documents/foo.pdf]
```

### One-time migration of existing files

Existing single-tenant files (uploaded before Phase 3) live in the unprefixed folders. They need to be **moved into `tenant_org1/`** because tenant #1 is `org1`.

```
Before:                          After:
storage/app/private/             storage/app/private/
  documents/                       tenant_org1/
    pan_card.pdf                     documents/
    registration.pdf                   pan_card.pdf
  certificates/                        registration.pdf
    cert_001.pdf                     certificates/
                                       cert_001.pdf
```

Backup is taken before this move. Once moved, the old paths in DB records still resolve correctly because the framework now auto-prefixes for tenant `org1`.

---

## 4. Queue jobs — remembering which tenant

### The problem

A queue job is just a row in `central.jobs` with a serialized payload. When a worker picks it up, it runs in **no tenant context** — so `Member::all()` would query whichever DB happened to be the default (usually central, which has no `members` table → crash).

### The fix — jobs become tenant-aware

When a job is dispatched while a tenant is active, the dispatch records **which tenant** queued it. When the worker picks the job up, it first **switches to that tenant's DB** before running the job's logic.

### Data flow

```mermaid
sequenceDiagram
    participant U as User on acme.fewaoms.com
    participant App as Laravel App<br/>(tenant context = acme)
    participant J as central.jobs table
    participant W as Queue Worker<br/>(no tenant context)
    participant T as tenantacme DB

    U->>App: clicks "Send renewal reminder"
    App->>App: SendRenewalReminder job created<br/>(tenant_id = acme stamped on payload)
    App->>J: INSERT job row<br/>(payload includes tenant=acme)
    Note over W: ...later...
    W->>J: read next job
    W->>W: payload says tenant=acme<br/>→ switch context
    W->>T: queries members, sends SMS, etc.
    W->>J: delete job row (done)
```

The jobs table stays in **central** (single shared queue). The tenant identity travels **inside the job payload**. The worker is a single shared process — but it puts on a different "hat" for each job.

### What this means for cross-tenant work

A job dispatched on `acme` can only ever read/write `tenantacme` data. Even if the worker just finished a job for `beta`, the next acme job switches the connection cleanly. No leakage.

---

## 5. Cache & sessions

### Cache — keys get prefixed

Without isolation, one tenant caching `settings.app_name = "Acme Doctors"` would overwrite the same key for `beta` if they share a cache pool.

```
Before:                          After:
cache:                           cache:
  settings.app_name              tenant_acme:settings.app_name
    = "Acme Doctors"               = "Acme Doctors"
  settings.app_name              tenant_beta:settings.app_name
    = "Beta Hospital" ← OVERWRITE!  = "Beta Hospital"
```

The prefix is added **automatically** by the framework based on the active tenant — application code still calls `Cache::get('settings.app_name')` without knowing about the prefix.

### Sessions — already isolated by virtue of being in the tenant DB

A user logged into `acme.fewaoms.com` has their session row written into `tenantacme.sessions`. A user on `beta.fewaoms.com` writes into `tenantbeta.sessions`. The session tables are in completely separate databases, so cross-tenant session sharing is structurally impossible.

```mermaid
flowchart LR
    A[👤 User on acme] --> SA[tenantacme.sessions]
    B[👤 User on beta] --> SB[tenantbeta.sessions]
    SA -.->|cannot reach| SB
```

---

## 6. Module toggles — two layers of "is this on?"

### Before Phase 3

A module like `finance` or `certificates` was either enabled or not, globally for the whole installation.

### After Phase 3 — two-layer gating

Whether a tenant can use a module depends on **both**:

1. **Their plan** allows it (set in central by superadmin)
2. **Their admin** has enabled it (set in tenant DB by tenant admin)

```mermaid
flowchart TD
    User[👤 Tenant user clicks<br/>'Issue Certificate']
    User --> Q1{Does tenant's plan<br/>include 'certificates'?}
    Q1 -- no --> Block1[❌ Plan upgrade required]
    Q1 -- yes --> Q2{Has tenant admin<br/>enabled 'certificates'?}
    Q2 -- no --> Block2[❌ Module disabled<br/>by your admin]
    Q2 -- yes --> Allow[✅ Feature accessible]
```

### Where the data lives

| Decision | Stored in | Set by |
|---|---|---|
| "Plan X allows module Y" | `central.plans.included_modules` (JSON) | Superadmin |
| "Tenant subscribed to Plan X" | `central.tenant_subscriptions.plan_id` | Superadmin |
| "Tenant has module Y turned on" | `central.tenants.enabled_modules` (JSON) | Tenant admin |

The check happens on every request to a feature route.

---

## 7. Branding — two scopes

Branding data lives in **two different places** depending on when it's needed.

### Pre-auth branding (before login)

The login page on `acme.fewaoms.com/admin/login` needs to show acme's logo and colors **before** anyone is logged in — meaning before the app has any way to query the tenant DB on behalf of a user.

This minimal branding (logo URL, primary color, app name) is stored in `central.tenants.data` JSON, which is read during tenant resolution.

### Post-auth branding (full theme)

Once a user is in, the full theme — fonts, secondary colors, dashboard layout, certificate styling — comes from `tenantacme.theme_settings`, edited by each tenant's admin via `/admin/settings/theme`.

```mermaid
flowchart LR
    Visit[🌐 Visit acme.fewaoms.com/admin/login]
    Visit --> Resolve[Resolve tenant from domain]
    Resolve --> CentralRead[Read central.tenants.data<br/>→ logo, primary color, name]
    CentralRead --> ShowLogin[Render login page<br/>with acme branding]
    ShowLogin --> Login[User logs in]
    Login --> SwitchDB[Switch to tenantacme DB]
    SwitchDB --> FullTheme[Read tenantacme.theme_settings<br/>→ full theme applied]
```

---

## 8. Where each kind of data lives — the master map

```mermaid
flowchart TD
    subgraph Central[📦 fewaoms_central]
        T[tenants registry]
        D[domains registry]
        J[jobs queue]
        SU[superadmin_users]
        P[plans]
        TS[tenant_subscriptions]
        TI[tenant_invoices]
        UR[usage_records]
    end

    subgraph TenantA[🏢 tenantacme]
        UA[users, members]
        AA[admin_users]
        SA[sessions]
        DocA[documents records]
        ThA[theme_settings]
        SetA[app_settings]
    end

    subgraph TenantB[🏢 tenantbeta]
        UB[users, members]
        AB[admin_users]
        SB[sessions]
        DocB[documents records]
        ThB[theme_settings]
        SetB[app_settings]
    end

    subgraph Disk[💾 Filesystem]
        FA[storage/.../tenant_acme/]
        FB[storage/.../tenant_beta/]
    end

    subgraph CacheLayer[⚡ Cache pool]
        CA[tenant_acme:* keys]
        CB[tenant_beta:* keys]
    end

    DocA -.->|points to| FA
    DocB -.->|points to| FB

    classDef central fill:#dbeafe,stroke:#2563eb
    classDef tenantA fill:#fef3c7,stroke:#d97706
    classDef tenantB fill:#dcfce7,stroke:#16a34a
    classDef shared fill:#f3e8ff,stroke:#9333ea

    class T,D,J,SU,P,TS,TI,UR central
    class UA,AA,SA,DocA,ThA,SetA,FA,CA tenantA
    class UB,AB,SB,DocB,ThB,SetB,FB,CB tenantB
    class CacheLayer,Disk shared
```

**Color key:**
- 🔵 Blue = central (one row per tenant)
- 🟡 Yellow = tenant A's data only
- 🟢 Green = tenant B's data only
- 🟣 Purple = physically shared resource, logically partitioned by prefix

---

## 9. The "isolation guarantee" — what Phase 3 promises

After Phase 3, you should be able to answer **yes** to all of these:

| Question | Why it matters |
|---|---|
| If I delete tenant acme, can I find every byte of their data? | Files in `tenant_acme/`, rows in `tenantacme` DB, cache keys with `tenant_acme:` prefix — all addressable as a single set |
| Can a bug in tenant acme's app code read tenant beta's files? | No — the filesystem path is auto-prefixed; code can't escape its tenant prefix |
| Can a queue job dispatched by acme accidentally update beta's DB? | No — the worker switches connection based on the tenant ID baked into the job |
| Can two tenants set the same cache key without colliding? | Yes — the framework auto-prefixes both writes |
| If tenant acme's plan loses the "finance" module, do their users lose access immediately? | Yes — every request checks the plan's allowed modules before serving the route |
| Can tenant acme's login page look different from tenant beta's, before either user logs in? | Yes — minimal branding lives in central and is read during tenant resolution |

---

## 10. What Phase 3 does **not** do

To keep the boundary clear:

- ❌ Does **not** introduce billing or invoices (that's Phase 4)
- ❌ Does **not** build the marketing/landing site (that's Phase 5)
- ❌ Does **not** add impersonation or data export (that's Phase 6)
- ❌ Does **not** touch the Flutter mobile app (that's Phase 7)
- ❌ Does **not** set up SSL/Nginx/backups (that's Phase 8)

Phase 3 is purely about **drawing the data boundaries** so that everything built on top — billing, exports, impersonation — has a clean per-tenant unit to operate on.

---

## 11. Cheat sheet

| Question | Answer |
|---|---|
| Where do uploaded files go? | `storage/app/private/tenant_{id}/...` — auto-prefixed |
| Where do queue jobs run? | Central worker, but each job switches connection to its tenant DB before running |
| Where does the cache live? | One shared cache pool, but every key is prefixed with `tenant_{id}:` |
| Where do sessions live? | In each tenant's own `sessions` table — physically separate DBs |
| Who decides if a module is on for a tenant? | Plan (superadmin) AND tenant admin must both say yes |
| Where is pre-login branding stored? | `central.tenants.data` JSON — read during domain resolution |
| Where is full branding stored? | `tenantacme.theme_settings` — edited by tenant admin post-login |
| What does Phase 3 NOT change? | Tenant DB schema, the provisioning flow, the superadmin UI, the central registry tables |
