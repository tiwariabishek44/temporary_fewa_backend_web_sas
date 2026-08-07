# "You" page — Facebook-style redesign (public `/you`)

- **Date:** 2026-07-05
- **Status:** Design — for approval, then execution
- **Driver:** Product request — make the public `/you` page a Facebook-style profile (banner + overlapping avatar + name/status + shortcut grid), for **all tenants**, guest and member, mobile and desktop.
- **Parent spec:** `docs/superpowers/specs/2026-06-28-member-portal-and-unified-fields-design.md` — this is the **completion of that spec's WS3** ("Facebook-style mobile-first you-page"), plus two additions the parent did not cover: a **module-shortcut grid** and a **desktop profile dropdown**.

## Goal

The public `/you` page (route `public.you` → `PublicYouController` → `resources/views/public/you.blade.php`) is the single destination of the mobile bottom-nav **You** tab and — after this work — the desktop top-nav profile menu. It branches on auth in one page:

- **Signed-in:** a Facebook-style profile — full-bleed cover banner, avatar overlapping bottom-left, name + verified/status beside it, then an **icon shortcut grid** of the member's private modules, then the digital ID card + account summary + actions.
- **Guest:** unchanged — the inline sign-in card.

Rolls out to every tenant automatically (shared multi-tenant web app); per-tenant differences fall out of **module gating** + **design tokens**. No per-tenant config, no client-fork edits.

## Current state — most of the infrastructure already exists

Verified in the codebase (2026-07-05):

| Capability | Status | Where |
| --- | --- | --- |
| `/you` route + controller + auth-branching view | ✅ exists | `routes/tenant-web.php:258`, `PublicYouController`, `public/you.blade.php` |
| Mobile bottom-nav **You** tab → `/you` | ✅ exists | `components/public/app-bottom-nav.blade.php`, `mobile-bottom-nav.blade.php` |
| Cover banner field + resolver + upload + authz + anonymize | ✅ exists | `users.profile_banner_path` / `users.profile_banner_file_id`; `User::profileBannerUrl()`; `FileUploadController` collection `profile_banner`; `UpdateProfileRequest`; `PrivateFileDownloadController`; `AnonymizeUserAction` |
| Facebook-style **hero** (cover + avatar + name + member_code + type + verified) | ✅ exists, display-only | `App\Livewire\User\Profile\MemberHero` + `livewire/user/profile/member-hero.blade.php` — but wired only into `/dashboard/profile` |
| Web cover/avatar **upload UI** | ✅ exists | `App\Livewire\User\Profile\Form` (`user.profile.form`) on `/dashboard/profile` |
| Verified-only **ID-card page** | ✅ exists | route `dashboard.id-card` → `IdCardShow` |
| Per-tenant **module gate** (`isModuleEnabled` + `Route::has`) | ✅ exists, already used by the bottom-nav | `Settings::isModuleEnabled()`, `MenuTree::routeModule()` |

**Consequence:** this is **not** a data-model change. No migration, no new upload UI, no new ID-card page. The signed-in `/you` view today still shows the plain interim version (greeting + card + "Manage profile & documents"); the FB hero simply was never brought over from the dashboard, and the shortcut grid + desktop dropdown do not exist yet.

## Scope

**In scope**
1. Share the existing hero and render it on `/you`.
2. A module-gated **member shortcut grid** (single source of truth), rendered on `/you` and reused by the desktop dropdown.
3. A **desktop top-nav profile dropdown** (authed mode of `NavbarActions`).
4. A **member support (tickets) web page** (`dashboard.support.*`) — the one shortcut destination that does not yet exist — mirroring the existing member ticket API onto a Livewire surface.

**Out of scope (explicit)**
- Any cover/avatar field or upload change (already shipped).
- The parent WS3 "member info sections / SubmissionSummary" body — `/dashboard/profile` keeps that; `/you` is the quick launcher, deliberately lighter.
- Web-push / notifications feed (parent WS5).
- Mobile Flutter apps (this is the responsive **web** surface only).

## Design

### A. Shared hero component — `<x-public.member-hero>`
Extract the **markup** of `livewire/user/profile/member-hero.blade.php` into a presentational Blade component `resources/views/components/public/member-hero.blade.php` that takes the already-resolved values (or resolves them from `auth('web')->user()` itself, matching `MemberHero::render()`). Then:
- `MemberHero` (Livewire, dashboard) renders `<x-public.member-hero .../>` — no behavior change on `/dashboard/profile`.
- `public/you.blade.php` (signed-in branch) renders the **same** `<x-public.member-hero />` in place of the current greeting header.

The component is display-only (no Alpine, no wire actions), so it renders cleanly under `layouts.public`. Its "Edit cover & photo" affordance links to the dashboard profile form (`route('dashboard.profile.index').'#profile-form'`). Banner falls back to a **brand-token gradient** when `profileBannerUrl()` is null (as the dashboard hero already does).

### B. Member shortcuts — one source of truth
`App\Support\Members\MemberShortcuts` returns an **ordered, module-gated** list. Each entry: `route`, `icon` (key), `label` (i18n), `module` (gate key or null), optional `badge` (e.g. unread count), optional `verifiedOnly` (bool). Filter reuses the exact gate the bottom-nav uses: `Route::has($route)` **and** (`module === null` or `Settings::isModuleEnabled($module)`), plus `verifiedOnly` ⇒ require `is_member && member.is_active`.

**First wave (the 6 — approved). Route targets confirmed against `routes/tenant-web.php`:**

| # | Label | Route (target) | Gate | Notes |
| --- | --- | --- | --- | --- |
| 1 | ID Card | `dashboard.id-card` | `id_card`, verifiedOnly | existing page |
| 2 | Notifications | `dashboard.notifications.index` | null-gate (auth only) | unread badge |
| 3 | Profile & Documents | `dashboard.profile.index` | — | edit + KYC docs |
| 4 | Invoices & Payments | `dashboard.invoices.index` | `membership`/`invoices` | dues / renewals |
| 5 | Membership / Renew | `dashboard.overview` (`tab=renewal`) | `membership` | status + renew via `RenewalService` |
| 6 | Support | `dashboard.support.index` (**new — see §E**) | auth-only | member tickets web page, built as part of this work |

Grid auto-fills: fewer enabled modules → fewer tiles, never an empty hole. Because filtering already drops tiles whose route is unregistered, any not-yet-built target simply won't render — the grid stays coherent. (2nd-wave candidates — Certificates, sector modules — deferred.)

Rendered by `<x-public.you-shortcuts>` (the icon grid: 3-up mobile / 6-up desktop) using the tenant design tokens.

### C. Desktop profile dropdown — authed mode of `NavbarActions`
Extend `App\View\Components\Public\NavbarActions` (+ `navbar-actions.blade.php`) with an **`authed`** branch: when `auth('web')->check()`, the right-side slot renders **avatar + first name → dropdown** instead of the Register/Login CTAs. The dropdown lists the same `MemberShortcuts` 6 + **Log out**. Applies across all three nav variants (classic/centered/compact) because they share this one component.

**No Alpine** (public pages don't load it): build the disclosure with `<details>`/`<summary>` (or `:focus-within`) + a small vanilla `@push('scripts')` snippet for Esc / outside-click close, per the public-page "vanilla JS in scripts stack" convention.

### D. `/you` signed-in body assembly
```
<x-public.member-hero />            {{-- banner + avatar + name + status --}}
<x-public.you-shortcuts />          {{-- the 6 icon tiles, module-gated --}}
<x-member-id-card :member :user />  {{-- existing flip/QR card, when member --}}
[account summary card]              {{-- existing: code / email / valid-until --}}
[Manage profile & documents] [Log out]
```
Guest branch unchanged (`@include('auth.partials.login-card')`).

### E. Member support (tickets) web page — `dashboard.support.*`
The only shortcut destination that does not exist. Build it as a member Livewire surface that **reuses the existing ticket domain** — do not add new models or a parallel API:
- **Models (reuse):** `App\Models\SupportTicket` (`user_id`, `member_id`, `category`, `status`, `assigned_admin_id`, `messages()`), `App\Models\SupportTicketMessage`. Statuses: `open` / `pending_admin` / `waiting_member` / `resolved` / `closed`; categories: `general` / `billing` / `technical`.
- **Logic (mirror):** the member ticket rules already live in `App\Http\Controllers\Api\V1\Support\{Ticket,TicketMessage,TicketCategory}Controller` (they power the mobile app). The web page must enforce the **same ownership scope** (a member sees only their own tickets: `user_id === auth id` / their `member_id`) and the same create/reply flow. Extract shared logic into a service if it isn't already, so web + API stay identical.
- **Routes (new):** `dashboard.support.index` (list + "new ticket") and `dashboard.support.show` (`{supportTicket}`, thread + reply), placed beside the other `/dashboard/*` member routes in `routes/tenant-web.php`, under the same member auth middleware group. Follow the `dashboard.invoices.index` / `dashboard.payments.show` precedent (list Livewire + detail Livewire, per-user ownership enforced).
- **Gate:** auth-only (no `tickets`/`support` module flag exists in `config/modules.php`), matching how the mobile app always shows tickets to signed-in members. Tile appears for any signed-in member.
- **UI:** tenant design tokens; bilingual; status chips reuse the semantic status tokens; no admin actions (assign/close) — those stay in `admin.support.tickets.*`.

## Responsive behavior

| | Mobile (`< lg`) | Desktop (`≥ lg`) |
| --- | --- | --- |
| Entry to `/you` | bottom-nav **You** tab (exists) | top-nav avatar → **dropdown** (new); dropdown items deep-link, "View my page" → `/you` |
| Hero | full-bleed banner, 96px avatar | taller banner, 120px avatar |
| Shortcut grid | 3 columns | 6 columns |
| ID card + account | stacked | 2-column row |

Banner is full-bleed (no horizontal container padding); page body never scrolls sideways.

## Data / migration
**None.** Reuses `users.profile_banner_file_id` + `User::profileBannerUrl()` and existing routes/components.

## Gating & tenancy / rollout
Shared web app → all tenants at once. A tile/link appears only when the tenant has that module (`isModuleEnabled`) and the route is registered. Colors come from tenant design tokens. No per-tenant or per-fork work.

## Testing
- **HTTP-smoke `/you`** (full page, per the Livewire-fragment caveat): guest → sign-in card; member → hero + grid + id-card. Assert grid tiles gate on module flags (module off ⇒ tile absent).
- **Unit** `MemberShortcuts`: ordering, module gate, `verifiedOnly` gate, badge.
- **Component** `NavbarActions`: authed ⇒ dropdown with the 6 + logout; guest ⇒ Register/Login CTAs.
- **Member support page** (`dashboard.support.*`): a member sees only their own tickets (ownership scope); can create a ticket + reply; cannot see another member's ticket (403/404); status transitions match the API. Mirror the API controller's ownership tests.
- **Regression**: `/dashboard/profile` hero unchanged after the extract.
- Bilingual (en/ne) labels; tenant design tokens; sharp edges / no `dark:`.

## Decisions
- **Support tile → RESOLVED (option B):** build a member tickets web page (`dashboard.support.*`) as part of this work, reusing the existing ticket models + API logic (see §E). All 6 tiles ship together.

## Open decisions
- **Hero reuse mechanism** (default, no block): **extract to `<x-public.member-hero>`** shared by dashboard + `/you`. Alternative: render `<livewire:user.profile.member-hero />` directly (faster, embeds Livewire in the public layout).
- **Desktop "View my page"** (default): dropdown header row links to `/you`, so the full page stays reachable on desktop.
- **Guest desktop `/you`** (default): keep the current inline login card (no split-hero); revisit later.
