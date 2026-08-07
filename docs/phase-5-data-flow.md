# Phase 5 — Public Marketing Site & Self-Service Signup: Plan

> The growth funnel. Phase 4 made tenants billable; Phase 5 makes them
> **acquirable** — strangers on the internet can land on fewaoms.com,
> pick a plan, sign up, and walk away with a working tenant of their own.

---

## 1. The big idea

Through Phase 4, every tenant is born by a superadmin clicking "Create Tenant"
in the back office. That works for design partners and hand-held onboarding,
but it doesn't scale. Phase 5 flips the funnel: the public domain
(`fewaoms.com` / `www.fewaoms.com`) becomes a **sales surface**, and the
"Create Tenant" path becomes a self-service form that any visitor can complete.

After Phase 5, the central domain answers four new questions:

1. **What is this product?** → marketing pages (home, features, pricing, about)
2. **What does it cost?** → public plans page driven by `central.plans`
3. **How do I sign up?** → guided signup → email verify → tenant provisioned
4. **Where do I land after signup?** → their new tenant subdomain, on a trial

```mermaid
flowchart LR
    subgraph Phase4[After Phase 4]
        T1[✅ Tenants billable]
        S1[✅ Plans + subscriptions]
        D1[✅ Dunning]
        M1[❌ Marketing site]
        SU1[❌ Self-service signup]
        L1[❌ Public plan catalog]
    end

    subgraph Phase5[After Phase 5]
        T2[✅ Tenants billable]
        S2[✅ Plans + subscriptions]
        M2[✅ Public marketing site]
        SU2[✅ Self-service signup funnel]
        L2[✅ Public pricing page]
        E2[✅ Email-verified provisioning]
        CMS2[✅ Editable marketing copy]
        SEO2[✅ SEO surface]
    end

    Phase4 --> Phase5
```

Phase 5 introduces **no new tenant data**. It writes to existing `central`
tables (`tenants`, `domains`, `tenant_subscriptions`) plus three new central
tables for marketing CMS and lead capture. The tenant DB is, again, untouched.

---

## 2. The five actors

| Actor | Role |
|---|---|
| **Visitor** | Anonymous; reads marketing pages, browses pricing, may submit a contact form |
| **Prospect** | Visitor mid-signup — has filled the form, awaits email verification |
| **Superadmin** | Edits marketing copy via CMS, configures public plan visibility, reviews leads |
| **Laravel app (central)** | Serves marketing pages, signup wizard, and verification endpoints |
| **Queue worker** | Same `ProvisionTenantJob` from Phase 2 — now triggered by signup, not just superadmin clicks |

Phase 5 deliberately reuses Phase 2's provisioning machinery. The only change
is *who* dispatches the job; the job itself stays identical.

---

## 3. Where new data lives

```mermaid
flowchart TD
    subgraph Central[📦 fewaoms_central]
        TT[tenants]
        TD[domains]
        TS[tenant_subscriptions]
        P[plans]

        subgraph Marketing[Marketing tables — new in Phase 5]
            SR[signup_requests<br/>·pre-verify holding pen·]
            ML[marketing_leads<br/>·contact form submissions·]
            MP[marketing_pages<br/>·CMS-managed content blocks·]
        end
    end

    SR -->|on verify| TT
    SR -->|chosen_plan_id| P
    TT -->|tenant_id| TS

    classDef central fill:#dbeafe,stroke:#2563eb
    classDef marketing fill:#fce7f3,stroke:#db2777

    class TT,TD,TS,P central
    class SR,ML,MP marketing
```

**Why a separate `signup_requests` table?**
A visitor filling the signup form does **not** become a tenant immediately.
They become a row in `signup_requests` with `status='pending_verification'`.
Only after they click the verification link in their email does
`ProvisionTenantJob` fire and a real `tenants` row appear. This:

- Prevents spam tenant DBs from being created by bots
- Lets us reserve the chosen subdomain without committing to it
- Gives a recovery path if email delivery fails
- Cleans up itself: pending requests expire after 24 hours

**Why `marketing_pages` instead of hard-coded Blade content?**
So marketing can ship copy changes without a deploy. Hero text, feature
blurbs, testimonials, FAQ — all editable from `/superadmin/marketing`,
bilingual (`title_en`/`title_ne`, `body_en`/`body_ne`), draft → published
workflow consistent with the rest of the CMS.

---

## 4. The signup funnel

```mermaid
stateDiagram-v2
    [*] --> Browsing: visit fewaoms.com
    Browsing --> ViewingPricing: click "Pricing"
    ViewingPricing --> StartedSignup: pick plan + click "Sign up"
    StartedSignup --> SubmittedForm: fill org name + admin email + subdomain
    SubmittedForm --> AwaitingVerification: signup_requests row inserted<br/>verification email sent
    AwaitingVerification --> Provisioning: clicks email link<br/>ProvisionTenantJob dispatched
    AwaitingVerification --> [*]: 24h elapsed → request expires
    Provisioning --> Onboarding: tenant DB ready<br/>trial subscription attached
    Onboarding --> [*]: redirected to acme.fewaoms.com<br/>logs in as initial admin
```

| Transition | Data event | Triggered by |
|---|---|---|
| `Browsing → ViewingPricing` | none | Visitor click |
| `ViewingPricing → StartedSignup` | plan id stashed in session | Visitor click |
| `SubmittedForm → AwaitingVerification` | `INSERT signup_requests`, send email | Form submit |
| `AwaitingVerification → Provisioning` | `signup_requests.status='verified'`, dispatch `ProvisionTenantJob` | Email click |
| `Provisioning → Onboarding` | Job creates `tenants`, `domains`, attaches trial subscription | Queue worker |
| `AwaitingVerification → expired` | hourly cleanup command flips stale rows to `expired` | Scheduler |

---

## 5. Anatomy of a `signup_requests` row

```
signup_requests row
├── id                     uuid                  (also serves as verify token base)
├── organization_name      "Acme Cooperative"
├── admin_name             "Pranjal Pandey"
├── admin_email            "pranjal@acme.np"
├── admin_phone            "+977-..."           (optional)
├── chosen_subdomain       "acme"               (validated against existing domains)
├── chosen_plan_id         42                   (FK to plans, nullable for "talk to sales")
├── locale                 "en" | "ne"
├── verification_token     hash                 (single-use, expires in 24h)
├── status                 pending_verification | verified | expired | rejected
├── ip_address             "203.0.113.7"        (rate limiting + abuse signals)
├── user_agent             "..."
├── verified_at            null | timestamp
├── tenant_id              null | "acme"        (set after provisioning)
├── created_at             ...
└── expires_at             created_at + 24h
```

### Subdomain reservation

The instant the form is submitted, `chosen_subdomain` is checked against:

1. The existing `domains` table (committed tenants)
2. Other **non-expired** `signup_requests` rows
3. A reserved-words blocklist (`www`, `admin`, `api`, `mail`, `app`, etc. — kept in config)

If any check fails, the form returns a validation error before the row is
inserted. Reservation lasts 24 hours — long enough for email round-trip,
short enough that a typo or abandoned signup releases the name quickly.

---

## 6. Email verification — why and how

```mermaid
sequenceDiagram
    autonumber
    participant V as Visitor
    participant App as Laravel App
    participant C as central DB
    participant Mail as Mailer
    participant W as Queue Worker

    V->>App: POST /signup (form)
    App->>App: validate (subdomain, email, plan)
    App->>C: INSERT signup_requests<br/>(status='pending_verification')
    App->>Mail: send VerifyEmail(token URL)
    App-->>V: "Check your inbox" page

    Note over V,Mail: ⏳ visitor opens email

    V->>App: GET /signup/verify/{token}
    App->>C: SELECT signup_requests WHERE token=...<br/>AND expires_at > now<br/>AND status='pending_verification'
    alt token valid
        App->>C: UPDATE signup_requests<br/>status='verified', verified_at=now
        App->>App: dispatch ProvisionTenantJob<br/>(with signup_request_id)
        App-->>V: "Provisioning your workspace" page (polls status)
        W->>C: ...creates tenant, domain, subscription...
        W->>C: UPDATE signup_requests SET tenant_id=...
        V->>App: poll → status='ready'
        App-->>V: redirect to acme.fewaoms.com (with single-use login link)
    else token expired or used
        App-->>V: "Link expired — start over" page
    end
```

**Why post-verification provisioning rather than pre-?**
Provisioning is expensive: it creates a database, runs migrations, seeds
roles, attaches a subscription. If we did this on form submit, every bot or
typo would leave behind orphan tenants. By gating provisioning behind a click
on a real email, we get a strong signal that the email is reachable and the
human is real — at the cost of a 30-second wait between form and workspace.

**Single-use login link**
The redirect to `acme.fewaoms.com` includes a one-shot signed URL that logs
the initial admin in without a password. They're then prompted to set a
password on their first authenticated page view. This avoids the
"create-account-then-immediately-login" handshake.

---

## 7. The public pricing page

The pricing page is a **read** of `central.plans` — no separate marketing data.
The plan model gets two new fields in Phase 5:

| Field | Purpose |
|---|---|
| `is_public` (bool) | Whether the plan appears on the public pricing page (vs. internal/legacy plans) |
| `public_sort_order` (int) | Display order on the pricing page |
| `marketing_features_en` / `marketing_features_ne` (json array) | Bullet list shown under each plan card (e.g., "Up to 500 members", "SMS notifications") |

`included_modules` (already on `plans`) stays the source of truth for **what
the plan unlocks**. The new `marketing_features_*` columns are pure copy —
human-friendly bullets that may or may not map 1:1 to module flags.

```mermaid
flowchart LR
    A[Visitor hits /pricing]
    A --> B[Controller queries plans<br/>WHERE is_public=true<br/>ORDER BY public_sort_order]
    B --> C[Render plan cards:<br/>name, price/cycle, marketing_features]
    C --> D{Visitor clicks 'Choose'}
    D --> E[Stash plan_id in session]
    E --> F[Redirect to /signup]
```

If no plan has `is_public=true` (fresh install), the pricing page renders a
"Contact us" card pointing to the lead form — no broken empty state.

---

## 8. The marketing CMS

Phase 5 introduces three editable **page types** in `marketing_pages`:

| Slug | Purpose |
|---|---|
| `home` | Landing page hero, value props, social proof, CTA |
| `about` | Company / team / mission |
| `contact` | Contact form copy + office details |

Each row holds a `blocks` JSON column — an ordered list of typed content
blocks (`hero`, `feature_grid`, `testimonial`, `faq`, `cta`, `richtext`).
The superadmin CMS at `/superadmin/marketing` renders a block editor;
the public site renders the same blocks in read mode.

Legal pages (`terms`, `privacy`, `refund`) reuse the **existing**
`TermsPage` / `PrivacyPolicyPage` models from the per-tenant CMS — but on
the central domain they're served from a central-scoped instance. This
deliberately reuses the bilingual-richtext editor that's already battle-
tested rather than building a parallel one.

---

## 9. Lead capture (contact form & newsletter)

```mermaid
flowchart TD
    A[Visitor fills contact form]
    A --> B[POST /contact]
    B --> C{Honeypot + rate limit OK?}
    C -- no --> D[Silently drop]
    C -- yes --> E[INSERT marketing_leads<br/>type='contact', status='new']
    E --> F[Send notification email<br/>to sales inbox]
    E --> G[Send acknowledgment to visitor]
```

`marketing_leads` columns: `type` (`contact` | `newsletter` | `demo_request`),
`name`, `email`, `phone`, `organization`, `message`, `locale`, `source_page`,
`status` (`new` | `contacted` | `converted` | `dismissed`), `ip_address`,
`user_agent`, timestamps.

**Anti-spam:** honeypot field, IP rate limit (5/hour), and a soft email
domain blocklist (configurable). No CAPTCHA in Phase 5 — revisit if abuse
surfaces.

Superadmin reviews leads at `/superadmin/marketing/leads` — list, filter,
mark contacted/converted/dismissed, optional CSV export.

---

## 10. Bilingual surface

Every visitor-facing page must render in `en` and `ne`:

| Source | How it's localized |
|---|---|
| `marketing_pages.blocks` | Each block has `_en` and `_ne` text fields |
| `plans.marketing_features_en/ne` | Read by current locale |
| Static UI strings (form labels, nav, CTAs) | Laravel translations under `lang/en` and `lang/ne` |
| Legal pages | Bilingual `TermsPage` / `PrivacyPolicyPage` (existing) |
| Validation messages on signup | Existing Laravel validator translations |

Locale resolution on the public site: `?lang=ne` query param wins, then
cookie, then `Accept-Language` header, then app default. The chosen locale
sticks to the cookie so the visitor doesn't re-pick on every navigation.

---

## 11. SEO surface

Phase 5 introduces (because we now have public pages worth indexing):

- **`sitemap.xml`** — generated dynamically from marketing routes + published `marketing_pages` + public `plans`
- **`robots.txt`** — allows the marketing surface, blocks `/superadmin`, `/admin`, all tenant subdomains' admin paths
- **Meta tags** — each marketing page has editable `meta_title_*`, `meta_description_*`, `og_image` fields in the CMS
- **Canonical URLs** — always `https://fewaoms.com/...` (without `www.`); a redirect from `www.` to apex enforces this
- **Structured data** — JSON-LD `Organization` and `Product` blocks on home and pricing pages

Tenant subdomains add `X-Robots-Tag: noindex` so search engines don't index
individual customers' workspaces — that's a deliberate privacy default,
overridable per-tenant in a future phase if a customer wants public profiles.

---

## 12. Settings reference

New keys in `central.platform_settings`, edited at `/superadmin/settings`:

| Key | Default | What it controls |
|---|---|---|
| `signup.public_enabled` | `true` | Master switch — when false, `/signup` returns "by invitation only" |
| `signup.verification_ttl_hours` | 24 | How long an unverified `signup_requests` row stays valid |
| `signup.subdomain_min_length` | 3 | Minimum subdomain length |
| `signup.subdomain_blocklist` | (config array) | Reserved words that can't be used as subdomains |
| `signup.rate_limit_per_ip_per_day` | 5 | Anti-abuse throttle on `/signup` POST |
| `marketing.contact_inbox` | (env-fallback) | Where contact form notifications are sent |
| `marketing.lead_rate_limit_per_ip_per_hour` | 5 | Anti-spam on `/contact` |

`PlatformSetting::get()` already falls back to a hard-coded `DEFAULTS` map,
so callers don't deal with nulls (same pattern as Phase 4).

---

## 13. Read paths — who reads what

| Surface | Reads | Where |
|---|---|---|
| Public home / about / contact | Published marketing page blocks | `central.marketing_pages WHERE slug=… AND status='published'` |
| Public pricing | Public plans + marketing features | `central.plans WHERE is_public=true ORDER BY public_sort_order` |
| `/signup` form | Plan name + price (read-only confirmation card) | `central.plans WHERE id = session.chosen_plan_id` |
| `/signup/verify/{token}` | Token row | `central.signup_requests WHERE verification_token=… AND expires_at > now` |
| Provisioning status poll | Signup state | `central.signup_requests WHERE id=… → tenant_id` |
| `/superadmin/marketing` | All marketing pages | `central.marketing_pages` |
| `/superadmin/marketing/leads` | All leads | `central.marketing_leads` |
| `sitemap.xml` | Marketing pages + public plans | `central.marketing_pages` + `central.plans WHERE is_public=true` |

---

## 14. Boundary with Phase 4 — clean handoff

The signup funnel hands off to Phase 4 at exactly one point: when
`ProvisionTenantJob` completes, the existing Phase-4 trial-attach branch
(see `phase-4-data-flow.md` §5) fires unchanged. No new code path; the
self-service tenant is born on the same trial subscription a superadmin-
created tenant would get.

This means:
- Trial duration is still controlled by `billing.trial_days`
- First invoice generation, dunning, suspension all behave identically
- The tenant detail page in superadmin shows the same data shape regardless of how the tenant was born
- A new column `tenants.created_via` (`superadmin` | `signup`) is the only signal of origin — useful for funnel analytics, not for any branching logic

---

## 15. Order of work — proposed sequencing

```mermaid
flowchart TD
    A[5.1 Marketing CMS scaffolding<br/>marketing_pages table + superadmin editor]
    B[5.2 Public marketing pages<br/>home, about, contact, legal]
    C[5.3 Plan model fields<br/>is_public, sort_order, marketing_features]
    D[5.4 Public pricing page]
    E[5.5 Signup funnel<br/>signup_requests + verify + dispatch]
    F[5.6 Onboarding handoff<br/>single-use login link → tenant subdomain]
    G[5.7 Lead capture<br/>contact form + leads inbox]
    H[5.8 SEO surface<br/>sitemap, robots, meta, canonical]
    I[5.9 Bilingual polish + QA]

    A --> B
    A --> C
    C --> D
    D --> E
    E --> F
    B --> G
    B --> H
    F --> I
    G --> I
    H --> I
```

Each step is independently shippable and reversible. The signup funnel
(5.5–5.6) is the highest-risk piece because it touches provisioning;
everything before it is read-only or CMS-internal.

---

## 16. The "Phase 5 guarantee" — what it promises

After Phase 5, you should be able to answer **yes** to all of these:

| Question | Why it matters |
|---|---|
| Can a stranger sign up without superadmin involvement? | The whole point of the phase |
| If a bot floods `/signup`, do orphan tenant DBs get created? | No — provisioning gates on email click |
| If marketing wants to change the home page hero, can they ship without a deploy? | Yes — `marketing_pages` CMS |
| Does the pricing page reflect the latest plan catalog? | Yes — direct read of `central.plans` |
| Does `/superadmin` get indexed by Google? | No — `robots.txt` blocks it |
| If signup is abused, can it be turned off? | Yes — `signup.public_enabled` setting |
| Does a self-service tenant differ in any way from a superadmin-created one once provisioned? | No, except for the `created_via` audit column |
| If the verification email never arrives, can the visitor recover? | Yes — they can re-submit (old request expires; new token issues) |

---

## 17. What Phase 5 does **not** do

To keep the boundary clear:

- ❌ No payment-on-signup (signup lands on a free trial; payment comes via Phase 4 invoice cycle)
- ❌ No SSO / Google sign-up (Phase 6 if requested)
- ❌ No A/B testing framework on marketing pages
- ❌ No referral / affiliate program
- ❌ No multi-step "schedule a demo" calendar integration (lead form is plain)
- ❌ No CAPTCHA — relying on honeypot + rate limit; revisit only if abuse surfaces
- ❌ No tenant-side billing self-service (still Phase 4b/Phase 6)
- ❌ No impersonation or customer success tooling (Phase 6)
- ❌ No public REST API for plans (admin REST API is permanently out of scope; public plan data is server-rendered only)

---

## 18. Cheat sheet

| Question | Answer |
|---|---|
| Where do marketing pages live? | `central.marketing_pages` |
| Where do leads live? | `central.marketing_leads` |
| Where do pending signups live? | `central.signup_requests` (24h TTL) |
| What URL does a visitor sign up at? | `https://fewaoms.com/signup?plan={id}` |
| What dispatches `ProvisionTenantJob` post-Phase-5? | The verify endpoint, after `signup_requests.status='verified'` |
| Can the same subdomain be requested twice in parallel? | No — reservation check spans both `domains` and live `signup_requests` |
| How are expired signup requests cleaned up? | Hourly command flips `status='expired'`; row is kept for analytics |
| Where do legal pages live? | Reuses tenant CMS models (`TermsPage`, `PrivacyPolicyPage`) on central scope |
| How does a self-signed-up tenant land in their workspace? | Single-use signed login URL on `acme.fewaoms.com`, set-password prompt on first authenticated page |
| What if a superadmin disables public signup mid-day? | `/signup` returns "by invitation only"; in-flight verifications continue working |
