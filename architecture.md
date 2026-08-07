# FewaOMS — Current Architecture (in plain English)

> Snapshot as of 2026-04-26. Source of truth: [plan.md](plan.md), [progress.md](progress.md), [web/CLAUDE.md](web/CLAUDE.md).

## 1. The 30-second pitch

Think of FewaOMS as an **apartment building**:

- The **building manager's office** = Superadmin panel (creates new apartments, manages billing, handles the lobby)
- Each **apartment** = One tenant organization (their own data, own door, own keys)
- The **lobby** = Marketing website on the root domain (placeholder for now)
- The **mobile app** = A keycard that can open any apartment you're a member of

Each apartment is fully sealed off — different MySQL database, different files, different users. Nobody peeks into another apartment's data.

---

## 2. High-level flow: who goes where?

```mermaid
flowchart TD
    Visitor[🌐 Visitor types a URL]

    Visitor -->|fewaoms.com| Central{Central Domain}
    Visitor -->|org1.fewaoms.com<br/>or custom domain| Tenant{Tenant Domain}

    Central --> Marketing[📄 Marketing site<br/>routes/marketing.php<br/><i>placeholder, Phase 5</i>]
    Central --> Superadmin[🛠️ Superadmin Panel<br/>/superadmin<br/>Livewire + Blade]
    Central --> CentralAPI[🔍 Central API<br/>/api/v1/orgs/&lt;slug&gt;<br/><i>org lookup for app</i>]

    Tenant --> TenantWeb[👥 Tenant Web<br/>routes/tenant-web.php<br/>admin panel + user dashboard]
    Tenant --> TenantAPI[📱 Tenant API<br/>routes/tenant-api.php<br/>/api/v1/* for Flutter]

    Superadmin -.manages.-> Tenant
    CentralAPI -.tells app where to go.-> TenantAPI

    classDef central fill:#e8f4fd,stroke:#2563eb
    classDef tenant fill:#fef3c7,stroke:#d97706
    class Central,Marketing,Superadmin,CentralAPI central
    class Tenant,TenantWeb,TenantAPI tenant
```

The router files in [web/routes/](web/routes/) are split by **audience**, not by HTTP method. `tenant.php` is the orchestrator — it loads `tenant-web.php` + `tenant-api.php` wrapped in stancl's `InitializeTenancyByDomainOrSubdomain` middleware so every request inside it auto-switches to the tenant's MySQL database.

---

## 3. The two databases (this is the key concept)

```mermaid
flowchart LR
    subgraph Central[(fewaoms_central — 1 database)]
        T[tenants]
        D[domains]
        SA[superadmin_users]
        P[plans, subscriptions,<br/>invoices, payments, usage]
        L[landing CMS tables]
        J[jobs, sessions, cache]
    end

    subgraph Tenant1[(oms_20 — Tenant org1)]
        U1[users, members, memberships<br/>news, notices, payments,<br/>certificates, ...]
    end

    subgraph TenantN[(future tenants — one DB each)]
        UN[same 141 tables<br/>seeded from template]
    end

    Central -.creates & tracks.-> Tenant1
    Central -.creates & tracks.-> TenantN
```

| Database | Lives where | What's in it | Who reads it |
|---|---|---|---|
| `fewaoms_central` | Always connected | Tenant registry, domains, superadmin users, billing schema, jobs/sessions/cache | Superadmin panel, marketing site, org lookup |
| `oms_20` (= tenant `org1`) | Connected only when `org1.fewaoms.com` is hit | All 141 existing tables (users, members, memberships, invoices, news…) | Admin panel, user dashboard, mobile API |
| Future `tenant_xxx` DBs | Connected only when their subdomain is hit | Same 141-table schema, freshly seeded | Same as above, scoped to that tenant |

**Layman version:** the central DB is the *building directory*. Each tenant DB is one apartment's *contents*. When a request comes in, stancl looks up the subdomain → finds the tenant → silently swaps Laravel's default DB connection to that tenant's database. Existing controllers, models, and Livewire components don't know anything changed.

---

## 4. The web stack (what's running on a request)

```mermaid
flowchart TD
    Req[HTTP Request]
    Req --> Mw[Middleware stack<br/>web/api + tenancy init]
    Mw --> Router{Which router?}

    Router -->|central domain| CR[Central routes]
    Router -->|tenant domain| TR[Tenant routes]

    CR --> SAlive[Superadmin Livewire<br/>Dashboard, Tenants, Domains, Users]
    CR --> CAPI[Central API controllers]

    TR --> AdminUI[Admin Panel<br/>Livewire + Blade<br/>app/Livewire/Admin/]
    TR --> UserUI[User Dashboard<br/>Livewire + Blade<br/>app/Livewire/User/]
    TR --> APIv1[REST API v1<br/>app/Http/Controllers/Api/V1/]

    AdminUI --> Services[Service Layer<br/>app/Services/*<br/><i>business logic</i>]
    UserUI --> Services
    APIv1 --> Services

    Services --> Models[Eloquent Models<br/>app/Models/*]
    Models --> DB[(Tenant MySQL<br/>auto-selected)]

    APIv1 --> Envelope[API envelope<br/>app/Support/Api/]
    Envelope --> Resp[JSON: success, data, meta, errors]
```

| Layer | Tech | Purpose |
|---|---|---|
| Routing | Laravel route files | Picks the right controller/component by URL + domain |
| UI (admin/user) | **Livewire 3 + Blade + Tailwind 4** | Server-rendered, reactive components — no separate frontend SPA |
| UI (mobile) | **Flutter + BLoC** | Native app, talks REST only |
| Controllers | `Http/Controllers/{Admin,Api/V1,Web,Superadmin}` | Thin — delegate to services |
| Business logic | `app/Services/*` (Membership, Payments, Certificates, Pricing…) | The "real" code |
| Helpers | `app/Support/*` (Calendar/Nepali dates, Api envelope, Permissions, Sms) | Cross-cutting utilities |
| Auth | Sanctum (API), `web` guard (users), `admin` guard (admins), **`superadmin` guard (new)** | Three separate guards — never mixed |
| Async | Laravel queues | Renewals, notifications, tenant provisioning |

---

## 5. The mobile app side

```mermaid
flowchart LR
    User[User opens app] --> OrgPick[Org selector<br/><i>Phase 7 — not built yet</i>]
    OrgPick -->|GET /api/v1/orgs/&lt;slug&gt;| Central[Central API resolves<br/>which tenant + base URL]
    Central --> AppCfg[App stores tenant base URL]
    AppCfg --> TenantCalls[All future calls hit<br/>org1.fewaoms.com/api/v1/*]
    TenantCalls --> BLoC[BLoC layer]
    BLoC --> Repo[Repository]
    Repo --> ApiClient[ApiClient<br/>+ envelope/cursor helpers]
```

The Flutter folder layout under [app/lib/](app/lib/) follows a **feature-first** structure: `core/` for shared infra (api, theme, i18n, notifications) and `features/` for vertical slices (membership, news, payments, certificates…). The lookup endpoint at [web/routes/api.php](web/routes/api.php) is the only central-domain API — everything else lives per-tenant.

---

## 6. What's done vs what's left

| Phase | Topic | Status |
|---|---|---|
| 1. Foundation (tenancy layer) | stancl install, central DB, route split, tenant model | ✅ **Done** (9/9) |
| 2. Superadmin panel | Login, layout, tenant CRUD, domain mgmt, dashboard | ✅ **Done** (6/6) |
| 3. Tenant isolation | File storage prefix, tenant-aware queues, branding | ⏳ Not started (0/5) |
| 4. Billing & usage | Plans, subscriptions, invoices, usage tracking | ⏳ Not started (0/5) |
| 5. Landing CMS | Marketing site templates + editor | ⏳ Not started (0/4) |
| 6. Advanced | Impersonation, exports, retention, analytics | ⏳ Not started (0/4) |
| 7. Flutter mobile | Org selector, dynamic base URL, white-label | ⏳ Not started (0/4) |
| 8. Infrastructure | Wildcard SSL, Let's Encrypt, Nginx, backups | ⏳ Not started (0/5) |

---

## 7. Strict rules that shape the architecture

| Rule | Why it matters |
|---|---|
| **No admin REST API** — admin always uses Livewire | Keeps admin features server-rendered + permission-gated centrally |
| **API envelope** `{success, data, meta, errors}` | Flutter parses one shape; cursor pagination lives in `meta` |
| **Service layer holds business logic** | Controllers/Livewire stay thin and testable |
| **Permissions-first RBAC** (not role checks) | Roles are bundles; gates check permission names |
| **Bilingual fields use `_en`/`_ne` suffixes** | Single column pair — no separate translations table |
| **Private files via signed URL controller** | Documents never served from raw storage paths |
| **Three guards never mix**: `web`, `admin`, `superadmin` | A user can never accidentally elevate; superadmin is a **separate table** in the **central DB** |
| **Database-per-tenant** | Hard isolation — no `tenant_id` mistakes possible |

---

## 8. Key takeaways

- The **monorepo** has two ships: `web/` (Laravel + admin + API) and `app/` (Flutter mobile), versioned independently but bound by the API contract.
- **stancl/tenancy v3** with **database-per-tenant** is the strongest isolation mode — no shared tables, no `tenant_id` columns to forget — at the cost of running N MySQL databases.
- Phases 1 and 2 are **complete** (tenancy layer + superadmin panel). The next critical step is **Phase 3** — tenant-aware files and queue jobs, since right now a queued job dispatched in tenant context will run in central context unless it carries the tenant ID.
