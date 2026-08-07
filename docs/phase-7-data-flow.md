# Phase 7 — Flutter Mobile: Data Flow

> Phase 1–6 turned the codebase into a multi-tenant SaaS. Each org lives at
> its own subdomain (`org1.oms.saas`, `org2.oms.saas`, …) with its own DB,
> files, and auth tokens. But the Flutter app was built against a single
> hard-coded API host. Phase 7 teaches the app how to **point itself at the
> right tenant** before login.

---

## 1. The big idea

Before Phase 7, the mobile app could only talk to one organization — whichever
host was baked into the build. After Phase 7 the same binary can serve any
tenant on the platform: the user names their org once, and the app
reconfigures itself for that tenant for the rest of the session.

| Question | Answer |
|---|---|
| "Which org am I logging into?" | **Org selector** — user types or picks a slug on first launch. |
| "How does the app find the tenant's API?" | **Central org-lookup** — `GET /api/v1/orgs/{slug}` returns the tenant's domain and branding. |
| "Can the login screen look like the tenant before they log in?" | **Pre-login branding** — colors, logo, name come back with the lookup, *before* the tenant DB is touched. |
| "Can a single tenant ship its own branded build?" | **White-label** — compile-time `--dart-define=ORG_SLUG=…` skips the selector. |
| "What if the user clicks a tenant URL?" | **Deep links** — `https://org1.oms.saas/...` resolves to org1, then routes to the target screen. |

Phase 7 introduces **no new tenant data** and **no new tenant routes**. The
only server-side surface is one central endpoint, and it's already live from
Phase 3.5.

---

## 2. The actors

| Actor | Role |
|---|---|
| **End user** | Opens the app, types a slug or taps a deep link, then logs in. |
| **Flutter app** | Holds the selected org in `SecureStorage`, rebuilds Dio's base URL when it changes. |
| **Central host (`fewaoms.com` / `oms.saas`)** | Serves `GET /api/v1/orgs/{slug}` — does NOT initialize tenancy. |
| **Tenant host (`{slug}.oms.saas`)** | Serves all real API calls (login, members, invoices, …) once the app has its address. |

---

## 3. Where data lives on the device

```
SecureStorage
├── selected_org = { slug, domain, name, branding }   ← survives restarts
└── auth_token  = sanctum token for the selected org  ← invalidated on org switch

AppConfiguration (in-memory, mutable)
└── baseUrl     = https://{domain}/api/v1            ← drives every Dio request
```

Switching orgs clears the auth token. A token issued by org A is meaningless
to org B's DB (Phase 3 isolation), so reusing it would just produce 401s.

---

## 4. Cold-start flow (generic build, first launch)

```mermaid
sequenceDiagram
    actor U as User
    participant App as Flutter app
    participant SS as SecureStorage
    participant Central as oms.saas
    participant Tenant as org1.oms.saas

    U->>App: open app
    App->>SS: read selected_org
    SS-->>App: null (first launch)
    App-->>U: show OrgSelectorPage

    U->>App: type "org1"
    App->>Central: GET /api/v1/orgs/org1
    Central-->>App: { domain, branding, status }
    App->>SS: persist selected_org
    App->>App: AppConfig.baseUrl = https://org1.oms.saas/api/v1
    App-->>U: show Login (branded with tenant colors/logo)

    U->>App: enter credentials
    App->>Tenant: POST /api/v1/auth/login
    Tenant-->>App: { token, user }
    App->>SS: persist auth_token
    App-->>U: dashboard
```

Every call after this — `members`, `invoices`, `notifications` — goes to
`org1.oms.saas`. The central host is only contacted again when the user
switches orgs.

---

## 5. Subsequent launches

```mermaid
flowchart TD
    Start[App opens]
    Q1{selected_org<br/>in SecureStorage?}
    Selector[Show OrgSelectorPage]
    Rebuild[AppConfig.baseUrl =<br/>https://{domain}/api/v1]
    Q2{auth_token<br/>still valid?}
    Login[Show Login screen<br/>branded for tenant]
    Home[Show dashboard]

    Start --> Q1
    Q1 -->|no| Selector
    Q1 -->|yes| Rebuild
    Rebuild --> Q2
    Q2 -->|no| Login
    Q2 -->|yes| Home
```

The selector is a one-time gate. After the first successful pick, the app
boots straight into the tenant.

---

## 6. The org-switch flow

```mermaid
sequenceDiagram
    actor U as User
    participant App as Flutter app
    participant SS as SecureStorage
    participant Central as oms.saas

    U->>App: tap "Switch org" in settings
    App->>SS: clear auth_token
    App-->>U: OrgSelectorPage (with recents)

    U->>App: pick "org2"
    App->>Central: GET /api/v1/orgs/org2
    Central-->>App: { domain, branding }
    App->>SS: overwrite selected_org
    App->>App: rebuild Dio baseUrl
    App-->>U: Login (now org2's branding)
```

The token is cleared **before** the lookup, not after — so a network failure
during lookup still leaves the app in a clean unauthenticated state.

---

## 7. Deep-link flow

When a tenant emails out a link like `https://org1.oms.saas/invoices/123`,
the app intercepts it:

```mermaid
flowchart LR
    Link[https://org1.oms.saas/invoices/123]
    Parse[extract slug = "org1"<br/>+ path = /invoices/123]
    Q{slug == current<br/>selected_org?}
    Skip[continue to /invoices/123]
    Switch[run org-switch flow,<br/>then route to /invoices/123]

    Link --> Parse --> Q
    Q -->|yes| Skip
    Q -->|no| Switch
```

The router holds the deep-link target across the org-switch + login flow so
the user lands on the right page after authenticating.

---

## 8. White-label build flow

A white-label build is a re-skin of the same binary, pinned to one tenant:

```bash
flutter build apk \
  --dart-define=ORG_SLUG=acme \
  --dart-define=APP_ID=com.acme.oms
```

```mermaid
flowchart TD
    Start[App opens]
    Q1{compile-time<br/>ORG_SLUG set?}
    Pin[selected_org = ORG_SLUG<br/>skip OrgSelectorPage forever]
    Generic[run normal cold-start flow<br/>see section 4]
    Login[Login, branded for the<br/>pinned tenant]

    Start --> Q1
    Q1 -->|yes| Pin --> Login
    Q1 -->|no| Generic
```

Build script (`scripts/build_whitelabel.sh`) parameterises:

- `--dart-define=ORG_SLUG=…` — pins the tenant
- `applicationId` (Android `build.gradle`) — separate installable app
- Bundle ID (iOS `Info.plist`) — separate App Store entry
- App icon + splash assets per tenant

The white-label binary never calls `GET /api/v1/orgs/{slug}` — it does still
need the tenant's domain at runtime, so either it's compiled in alongside the
slug, or the first launch makes the lookup once and caches it forever.

---

## 9. The single server-side endpoint

```
GET /api/v1/orgs/{slug}        →  Central host, no tenancy
```

Returns:

```json
{
  "success": true,
  "data": {
    "id": "01HXX…",
    "name": "Acme Co-op",
    "slug": "acme",
    "domain": "acme.oms.saas",
    "status": "active",
    "branding": {
      "app_name": "Acme",
      "logo_url": "https://…",
      "primary_color": "#0F766E",
      "secondary_color": "#…",
      "accent_color": "#…"
    }
  }
}
```

Errors:

- `404 ORG_NOT_FOUND` — slug doesn't exist, or tenant is suspended/deleted

This is the only endpoint Phase 7 needs from the central host. Everything
else — login, members, invoices, notifications — already exists at the
tenant level from Phases 1–4.

---

## 10. What Phase 7 doesn't change

- **No new server APIs beyond the org-lookup.** The tenant `/api/v1/*`
  surface is unchanged.
- **No new server tables.** Phase 7 is purely a client effort plus the one
  central endpoint that Phase 3.5 already shipped.
- **No new auth model.** Sanctum tokens still live in each tenant's DB; the
  app just holds one at a time.
- **No central login.** Users do not authenticate against `oms.saas`; they
  always authenticate against their tenant.
- **No automatic org discovery.** The user must know their slug (or arrive
  via a tenant link). There is no "search orgs by name" endpoint.

---

## 11. The Phase 7 promise, restated

After Phase 7 the mobile app answers:

- "Which org is this?" → user picks once; persists across restarts.
- "Where do I send my login?" → the tenant's own subdomain, resolved from
  the central directory.
- "What does this org look like?" → branding loaded before login.
- "Can we ship a single-tenant branded build?" → yes, one build flag.
- "Can a tenant link open the right tenant?" → yes, deep links resolve and
  switch orgs as needed.

That closes the gap between the multi-tenant server (Phases 1–6) and the
mobile client.

---

## 12. Cheat sheet

| Question | Answer |
|---|---|
| Where does the app's API base URL come from? | The `domain` field of `GET /api/v1/orgs/{slug}` |
| Is the org choice persisted? | Yes — `SecureStorage.selected_org` |
| What happens to the auth token when the user switches orgs? | Cleared — tokens are tenant-scoped |
| Does the central host ever see login credentials? | No — login goes straight to the tenant subdomain |
| Can the same binary be a white-label build? | Yes, via `--dart-define=ORG_SLUG=…` |
| Is any of this implemented? | Server: yes (org-lookup, Phase 3.5). Flutter: not yet — all 4 sub-tasks open |
