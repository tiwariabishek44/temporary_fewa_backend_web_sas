# Tenant Creation — Data Flow

> What data moves where when a superadmin creates a new tenant.
> No code. Just data, actors, and the sequence of moves.

---

## 1. The actors

```mermaid
flowchart LR
    Browser[🖥️ Superadmin's<br/>Browser]
    Server[⚙️ Laravel App]
    Central[(📦 fewaoms_central<br/>MySQL DB)]
    NewDB[(🆕 tenantacme<br/>MySQL DB)]
    Queue[📥 Job Queue<br/>stored in central.jobs]
    Worker[👷 Queue Worker<br/>separate process]

    Browser <--> Server
    Server <--> Central
    Server -->|creates| NewDB
    Server -->|writes job| Queue
    Worker -->|reads job| Queue
    Worker <--> Central
    Worker <--> NewDB
```

| Actor | Role |
|---|---|
| **Browser** | Holds the form data the superadmin types |
| **Laravel App** | Receives form, orchestrates everything |
| **fewaoms_central** | Always-on database holding tenant registry, domain registry, queue, sessions |
| **tenantacme** | Brand new database created during the flow — ends up holding the tenant's actual data |
| **Job Queue** | A row in `central.jobs` table waiting for a worker |
| **Queue Worker** | A background process that reads queue rows and executes them |

---

## 2. What data goes in, what comes out

### Input data (from the form)

```
┌─────────────────────────────────────┐
│  Form fields                        │
├─────────────────────────────────────┤
│  name           : "Acme Doctors"    │
│  slug           : "acme"            │
│  admin_name     : "Dr. Sharma"      │
│  admin_email    : "dr@acme.org"     │
│  enabled_modules: [membership,      │
│                    documents,       │
│                    finance]         │
└─────────────────────────────────────┘
```

### Output data (after the flow finishes)

```
┌────────────────────────────────────────┐
│  fewaoms_central                       │
├────────────────────────────────────────┤
│  +1 row in tenants                     │
│  +1 row in domains                     │
│  +1 row in jobs (consumed by worker)   │
└────────────────────────────────────────┘

┌────────────────────────────────────────┐
│  tenantacme  (didn't exist before)     │
├────────────────────────────────────────┤
│  141 tables created                    │
│  ~50 rows seeded across:               │
│    • roles, permissions                │
│    • app_settings, theme_settings      │
│    • document_types                    │
│    • districts, municipalities         │
│    • payment_methods                   │
│    • static_pages                      │
│  +1 admin_users row (the first admin)  │
└────────────────────────────────────────┘
```

---

## 3. The sequence — phase by phase

The flow has **two phases**: synchronous (happens while the form is loading) and asynchronous (happens after the form returns).

```mermaid
sequenceDiagram
    autonumber
    participant B as Browser
    participant L as Laravel App
    participant C as fewaoms_central
    participant T as tenantacme<br/>(new DB)
    participant Q as Job Queue
    participant W as Queue Worker

    rect rgb(232, 244, 253)
    Note over B,W: PHASE 1 — Synchronous (form is "loading")
    B->>L: form data (name, slug, admin info, modules)
    L->>C: INSERT tenants row<br/>(status = 'trial')
    L->>L: TenantCreated event fires
    L->>T: CREATE DATABASE tenantacme
    L->>T: run 141 migrations<br/>(empty tables)
    L->>C: INSERT domains row<br/>(domain='acme', tenant='acme')
    L->>Q: INSERT job row<br/>(provision job, payload = tenant info)
    L-->>B: "Tenant created, provisioning..."<br/>(form closes)
    end

    rect rgb(254, 243, 199)
    Note over B,W: PHASE 2 — Asynchronous (background, takes seconds)
    W->>Q: read next job
    W->>C: read tenant row → find DB name
    W->>T: switch connection to tenantacme
    W->>T: seed roles + permissions
    W->>T: seed settings + theme
    W->>T: seed districts (Nepal data)
    W->>T: seed document types
    W->>T: seed payment methods
    W->>T: seed static pages
    W->>T: INSERT admin_users row<br/>(name, email, hashed password)
    W->>T: attach super_admin role to admin
    W->>C: UPDATE tenants<br/>set status='active'
    W->>Q: mark job done<br/>(delete row)
    end
```

---

## 4. Where each piece of data ends up

```mermaid
flowchart TD
    Form[📝 Form input]

    Form --> N{name}
    Form --> S{slug}
    Form --> AN{admin_name}
    Form --> AE{admin_email}
    Form --> M{enabled_modules}

    N -->|copied| TR[central.tenants.name]
    S -->|copied| TR2[central.tenants.id<br/>central.tenants.slug]
    S -->|used to compute| DB[(database name<br/>= tenant + slug<br/>= 'tenantacme')]
    S -->|copied| DOM[central.domains.domain]
    AN -->|copied| TR3[central.tenants.admin_name]
    AN -->|copied| AU[tenantacme.admin_users.name]
    AE -->|copied| TR4[central.tenants.admin_email]
    AE -->|copied| AU2[tenantacme.admin_users.email]
    M -->|copied as JSON| TR5[central.tenants.enabled_modules]

    Auto[🔧 Auto-generated]
    Auto -->|random 16 chars| PW[temp password<br/>→ hashed → admin_users.password]
    Auto -->|now| TS[tenants.created_at<br/>domains.created_at<br/>etc.]

    classDef central fill:#dbeafe,stroke:#2563eb
    classDef tenant fill:#fef3c7,stroke:#d97706
    class TR,TR2,TR3,TR4,TR5,DOM,DB central
    class AU,AU2,PW tenant
```

**Color key:** blue = central DB, yellow = tenant DB.

---

## 5. The two databases side by side

### Before the flow

```
┌──────────────────────────────────┐
│ fewaoms_central                  │
├──────────────────────────────────┤
│ tenants:    [org1]               │
│ domains:    [org1]               │
│ jobs:       (empty)              │
│ superadmin_users: [admin]        │
└──────────────────────────────────┘

❌ tenantacme database does not exist
```

### Right after Phase 1 (form returns)

```
┌──────────────────────────────────┐
│ fewaoms_central                  │
├──────────────────────────────────┤
│ tenants:    [org1, acme*]        │  *status='trial'
│ domains:    [org1, acme]         │
│ jobs:       [provision-acme]     │  ← waiting
│ superadmin_users: [admin]        │
└──────────────────────────────────┘

┌──────────────────────────────────┐
│ tenantacme                       │
├──────────────────────────────────┤
│ 141 empty tables                 │  ← schema only
│ users:           (empty)         │
│ admin_users:     (empty)         │
│ roles:           (empty)         │
│ theme_settings:  (empty)         │
│ ...                              │
└──────────────────────────────────┘
```

### After Phase 2 (worker finishes)

```
┌──────────────────────────────────┐
│ fewaoms_central                  │
├──────────────────────────────────┤
│ tenants:    [org1, acme*]        │  *status='active'
│ domains:    [org1, acme]         │
│ jobs:       (empty)              │  ← consumed
│ superadmin_users: [admin]        │
└──────────────────────────────────┘

┌──────────────────────────────────┐
│ tenantacme                       │
├──────────────────────────────────┤
│ admin_users:     [Dr. Sharma]    │
│ roles:           [super_admin,   │
│                   admin, member] │
│ permissions:     [~50 rows]      │
│ theme_settings:  [defaults]      │
│ app_settings:    [defaults]      │
│ districts:       [77 rows]       │
│ document_types:  [defaults]      │
│ ...                              │
└──────────────────────────────────┘

✅ acme.oms.saas:8000 is now a working tenant
```

---

## 6. Failure modes — what happens if something breaks mid-flow

```mermaid
flowchart TD
    A[Form submit] --> B{tenants INSERT ok?}
    B -- no --> X1[❌ Show validation error<br/>Nothing changed]
    B -- yes --> C{CREATE DATABASE ok?}
    C -- no --> X2[❌ tenant row exists<br/>but no DB<br/>orphaned record]
    C -- yes --> D{Migrations ok?}
    D -- no --> X3[❌ DB exists, partial schema<br/>job not yet queued]
    D -- yes --> E{Domain INSERT ok?}
    E -- no --> X4[❌ Tenant + DB but no domain<br/>= unreachable]
    E -- yes --> F{Job dispatched?}
    F -- yes --> G[✅ Form returns success]

    G --> H{Worker running?}
    H -- no --> X5[⏸️ Tenant DB empty,<br/>status stuck on 'trial'<br/>= unusable until worker runs]
    H -- yes --> I{Seeders ok?}
    I -- no --> X6[❌ Provisioning marked failed<br/>tenant marked pending_deletion]
    I -- yes --> J[✅ Tenant fully active]

    classDef bad fill:#fee2e2,stroke:#dc2626
    classDef good fill:#d1fae5,stroke:#059669
    classDef warn fill:#fef3c7,stroke:#d97706
    class X1,X2,X3,X4,X6 bad
    class G,J good
    class X5 warn
```

**Most common real-world failure:** the worker isn't running. The tenant exists in the registry, the DB exists with empty tables, but it has no admin user and no settings. The fix is just to start the worker — the queued job is still waiting.

---

## 7. Data flow at request time (after tenant exists)

Once the tenant is created, here's what happens to data when someone visits `acme.oms.saas:8000/admin/login`:

```mermaid
flowchart LR
    Req[🌐 GET acme.oms.saas:8000/admin/login]
    Req --> DNS[/etc/hosts<br/>→ 127.0.0.1]
    DNS --> Server[Laravel<br/>extracts subdomain: acme]
    Server --> Lookup1[Query: central.domains<br/>WHERE domain='acme']
    Lookup1 --> Lookup2[Query: central.tenants<br/>WHERE id='acme']
    Lookup2 --> Switch[Switch default DB<br/>→ tenantacme]
    Switch --> Page[Render admin login page]
    Page --> Login[POST credentials]
    Login --> Auth[Query: tenantacme.admin_users<br/>WHERE email=...]
    Auth --> Done[✅ Logged in to acme]
```

**Key insight:** the central DB is consulted **once** per request (to figure out which tenant). After that, all data flows in and out of the tenant's DB. Login, member queries, news posts, payments — all of it touches only `tenantacme`.

---

## 8. Cheat sheet

| Question | Answer |
|---|---|
| Where does the form data first land? | `central.tenants` row |
| Who creates the new database? | The Laravel app (synchronous), via stancl's `CreateDatabase` job |
| Who fills the new database with data? | The queue worker, via `ProvisionTenantJob` |
| What links a domain to a database? | `central.domains.tenant_id` → `central.tenants.id` → `tenants.tenancy_db_name` (auto-built from `id`) |
| What's the password the admin gets? | A random 16-char string, generated by the worker, stored hashed in tenant DB and plaintext-temporarily in `central.tenants.data` JSON for emailing |
| What if I create a tenant without a worker? | Tenant DB exists but is empty; status stays `trial`; no admin user → unusable until worker runs |
| When is the tenant DB actually deleted? | Only when superadmin deletes the tenant — fires `TenantDeleted` event → runs `DeleteDatabase` job |
