# SP1 — Mobile content-rendering map for Sub-Orgs

- **Date:** 2026-07-05
- **Scope:** READ-ONLY research to plan the sub-orgs (suborgs) mobile phase (P4 of the web design spec `web/docs/superpowers/specs/2026-07-03-sub-organizations-design.md`).
- **Repos inspected:**
  - `fewaoms_clients_apps/ncda/` — the **deployed reference** client app (per-client fork, compile-time tenant).
  - `fewaoms-master/` — the **white-label master app** (runtime org-selector + SDUI + shared `packages/oms_core`). This is the future direction and the natural home of the suborg feature.
  - `fgea-demo-app` — **NOT checked out in this workspace.** It is a separate GitHub repo (`fewatechnologies/fgea-demo-app`); its `sub_orgs` scaffold is documented but not present locally (see §2).

---

## 0. TL;DR

- **Two mobile architectures coexist today:**
  1. **Per-client fork (ncda, namf, lak, …)** — one app per tenant, tenant identity is a **compile-time constant** (`TenantConstants.baseUrl` = the tenant subdomain). Home is the **legacy fixed-shape feed** `/api/v1/app/home`. **No SDUI, no org selector.**
  2. **Master white-label (`fewaoms-master`)** — one app, **runtime org selection** from a bundled registry (`assets/tenants.json`), shared logic in `packages/oms_core`, home rendered via **SDUI** (`SduiScreenView` over `/api/v1/app/screen/{screen}` — currently reading **bundled asset fixtures**, not the API). This app already has the org-picker + org-switch pattern that a **suborg selector should mirror**.
- **Tenant is identified purely by host/base-URL** — the app picks `https://<tenant>.fewaoms.com` and every `/api/v1/*` call goes there. **No `X-Tenant` / `X-Sub-Org` header exists anywhere**; the only request headers are `Accept`, `Accept-Language`, `Authorization: Bearer`.
- **The `fgea` `sub_orgs` scaffold is not in this workspace** — it lives in the external `fgea-demo-app` repo. What we know of it comes from `fewaoms_clients_apps/sanakishan/docs/extrafeatures.md:100-129`.
- **Recommendation (short):** Build the suborg feature in `fewaoms-master`/`oms_core`, mirroring the existing org-selector. Prefer **host-based suborg switching** (swap `TenantContext.baseUrl` to the suborg's nested subdomain / custom domain) as primary, with an **`X-Sub-Org` header fallback** injected in the one Dio interceptor for cases where the same base host serves multiple suborgs. Add a **suborg dimension to the home-feed / SDUI cache keys** on the client (ETag storage key today is suborg-blind). Details in §4.

---

## 1. Home / content rendering (ncda reference + master)

### 1.1 ncda (deployed reference) — legacy fixed-shape home feed

**Path:** app boot → `HomeFeedCubit` → `HttpHomeFeedRepository.fetchFeed()` → `GET /api/v1/app/home?lang=<locale>` → `HomeFeed.fromJson`.

- Repository + endpoint: `fewaoms_clients_apps/ncda/lib/features/home/data/home_feed_repository.dart:6` (doc), `:52` (`GET /api/v1/app/home`).
  - Sends `If-None-Match` from a stored ETag (`_etagStorageKey = 'home_feed.etag'`, `:36`) and handles **304 Not Modified** to keep prior state (`:59-65`). **This ETag key is a single global key — it has no tenant/suborg dimension** (relevant for §4 cache bleed).
- Model (the fixed feed shape): `fewaoms_clients_apps/ncda/lib/features/home/models/home_feed.dart`
  - `HomeFeed` fields: `viewer`, `navigation`, `hero`, `who_we_are`, `president_message`, `vision`, `upcoming_events`, `latest_press_releases` (`:20-57`).
  - `HomeViewer` — auth state + `user_type` (`guest|registered|applicant|member`) + unread count (`:112-153`).
  - `HomeNavigationFlags` — **server-driven per-module nav gating** baked into the feed: `news, notices, events, press_releases, board_members, founding_members, media_gallery, downloads, fund_raiser, members_directory, about, contact, vision` (`:155-221`). This is how the home decides which tiles/sections to show.
- Bloc/state: `fewaoms_clients_apps/ncda/lib/features/home/bloc/` (`home_feed_cubit.dart`, `home_overview_cubit.dart`, `home_latest_updates_cubit.dart`, `home_content_tab_cubit.dart`, `home_invoice_cubit.dart`).
- Widgets (fixed sections, not SDUI): `fewaoms_clients_apps/ncda/lib/features/home/widgets/` — `home_hero_banner`, `home_who_we_are_section`, `home_president_message_section`, `home_vision_mission_section`, `home_upcoming_events_section`, `home_latest_press_releases_section`, `home_board_members_section`, `home_shortcuts_section`, `home_highlights_card`, `marquee_strip`, DDA renewal variants under `renewal/`.
- **There is no SDUI in ncda** — confirmed: `grep -i sdui` over `ncda/lib` returns nothing.

### 1.2 ncda — News, Notices and other content (list/detail endpoints)

All content beyond the home feed goes through one repository:
`fewaoms_clients_apps/ncda/lib/features/content/data/content_repository.dart` (`HttpContentRepository`). Endpoints consumed:

| Content | Endpoint | ref |
|---|---|---|
| Notices list (cursor) | `GET /api/v1/notices?page_size&cursor&valid_only&publish_status&lang` | `content_repository.dart:128` |
| Notice detail | `GET /api/v1/notices/{id}` | `:149` |
| News list (cursor) | `GET /api/v1/news?page_size&cursor&publish_status&category&lang` | `:165` |
| News categories | `GET /api/v1/news/categories` | `:185` |
| News detail | `GET /api/v1/news/{idOrSlug}` | `:207` |
| Home banner | `GET /api/v1/site/home` (reads `.banner`) | `:112` |
| President message | `GET /api/v1/site/president-message` | `:221` |
| Board members | `GET /api/v1/board/members` (+ `/{id}`) | `:249`, `:293` |
| Vision page | `GET /api/v1/vision/{slug}` | `:305` |
| Founding members | `GET /api/v1/founding-members` | `:319` |
| Press releases | `GET /api/v1/press-releases` (+ `/categories`, `/{idOrSlug}`) | `:355`, `:376`, `:398` |
| Events | `GET /api/v1/events` (+ `/categories`, `/{idOrSlug}`) | `:414`, `:434`, `:456` |

- News bloc: `fewaoms_clients_apps/ncda/lib/features/news/bloc/news_list_bloc.dart` (+ `news_list_event/state.dart`); view `features/news/view/news_page.dart`.
- Notices bloc: `fewaoms_clients_apps/ncda/lib/features/content/bloc/notices_cubit.dart` (+ `notices_state.dart`); view `features/notices/view/notices_page.dart`, card `features/notices/widgets/notice_card.dart`.
- Content models: `features/content/models/` (`notice.dart`, `news_article.dart`, `press_release.dart`, `board_member.dart`, `vision_page.dart`, `president_message.dart`, `home_banner.dart`, `founding_member.dart`).
- All lists use the shared cursor helper `core/api/cursor_page.dart` (`parseCursorPage`, `meta.cursors`).

### 1.3 Master (`fewaoms-master`) — SDUI home + shared `oms_core`

The master keeps the **legacy home feed** AND adds an **SDUI path**, selected per tenant:

- **Legacy feed** — identical to ncda: `packages/oms_core/lib/features/home/data/home_feed_repository.dart:52` → `GET /api/v1/app/home`; model `packages/oms_core/lib/features/home/models/home_feed.dart`.
- **SDUI runtime** — `packages/oms_core/lib/core/sdui/`:
  - `sdui_source.dart` (interface) + `AssetSduiSource` (bundled fixtures) + `http_sdui_source.dart` (`HttpSduiSource`).
  - `HttpSduiSource` endpoints: `GET /api/v1/app/screen/{screen}?layout={layout}` (`http_sdui_source.dart:23-27`) and `GET /api/v1/app/nav?layout={layout}` (`:31-36`). **Note the header comment `:6-11`: "Ready to use but not yet wired" — tenants are flipped from asset to API one at a time once the backend composer ships.**
  - `sdui_source_factory.dart` — `sduiSourceFor({source, apiClient})`: `source == 'api'` → HTTP, else asset fixtures.
  - `sdui_screen_cubit.dart`, `sdui_screen_view.dart`, `sdui_models.dart` (`SduiScreen`/`SduiNav`), `sdui_widget_registry.dart`, `sdui_action_handler.dart`, `sdui_icon_registry.dart`.
- **Home wiring:** `packages/oms_core/lib/features/home/view/layout_home_pages.dart:32-41` builds `SduiScreenCubit(source: sduiSourceFor(source: context.read<TenantConfig>().source, …), layout: 'federation', screen: …)` then renders through `SduiScreenView(registry: buildHomeSduiRegistry())`. So **which source (asset vs API) and which layout are per-tenant config**, not hard-coded.
- **SDUI home widgets:** `packages/oms_core/lib/features/home/sdui/` — `home_sdui_registry.dart`, `sdui_hero_banner.dart`, and `widgets/` (`sdui_content_rail`, `sdui_info_card`, `sdui_marquee`, `sdui_membership_card`, `sdui_update_list`).
- **Layout selection:** `packages/oms_core/lib/core/layout/data/asset_layout_resolver.dart` maps a tenant → `LayoutDescriptor{layoutId}` via `assets/layouts.json` keyed by tenant **id**; falls back to `TenantConfig.archetype` (`:52-56`). Layout ids in use: `federation`, `healthcare`, `cooperative`, `chamber`, `showcase`.
- **Bundled SDUI fixtures:** `fewaoms-master/assets/sdui/<layout>/home.json` + `nav.json` for `cooperative`, `federation`, `healthcare`. `assets/layouts.json` is the "client-side stand-in for the pre-login org-resolve endpoint" (its own `_comment`).
- News/Notices in master are the **same endpoints/repository** as ncda: `packages/oms_core/lib/features/content/data/content_repository.dart:128` (`/api/v1/notices`), `:165` (`/api/v1/news`); notices view `packages/oms_core/lib/features/notices/view/notices_page.dart:47` (`NoticesCubit`).

**SDUI vs legacy summary:** Deployed client apps (ncda etc.) = **legacy fixed feed only**. Master = **legacy feed + SDUI**, SDUI currently backed by **local asset fixtures** with an HTTP source ready but unwired. The backend already has an SDUI composer (`app/Services/Sdui/SduiComposer.php`, `SduiScreenController`) per the web spec — the mobile HTTP source targets it.

---

## 2. The `fgea` `sub_orgs` scaffold (documented, NOT in this workspace)

**Important:** No `sub_orgs` feature directory exists in any locally-checked-out app (`find … -type d -name sub_orgs` → nothing; `grep -i 'sub_?org|master.?broadcast'` over the Dart of all client apps + master → **zero code hits**, only docs). The scaffold lives in the **external `fgea-demo-app` repo** on the `main`/`production` branches, which is not cloned here.

What we know, from `fewaoms_clients_apps/sanakishan/docs/extrafeatures.md:100-129` (a cross-repo feature comparison, generated 2026-05-18) and the web design spec §12/§16:

- **`sub_orgs` module** (`extrafeatures.md:115`): *"Sub-organization / multi-tenant support (**picker**, **suspended-org screens**, **master broadcast badge**, **sub-org selector field**)."* — fgea only (`:155`).
- fgea also carries supporting **core modules** the other apps lack (`:118-124`): `core/bloc` (`cursor_list_cubit`, `app_status`), `core/database` (local DB / drift), `core/errors`, `core/observability`, `core/permissions`.
- The four scaffold pieces the web spec names (`2026-07-03-sub-organizations-design.md:61`, `:256`, `:307`):
  1. **Org picker** — choose a suborg (analogous to the master's `SelectorApp`).
  2. **Suspended-org screen** — shown when a suborg's `status = suspended` (mirrors the web suborg `status` enum, spec §4.1).
  3. **Master-broadcast badge** — marks content owned by the master (broadcast down) vs the suborg's own content.
  4. **Sub-org selector field** — the in-app control to switch the active suborg.
- How it is **gated**: per the extrafeatures inventory this is a **module toggle** enabled only for the `fgea` build (module key `sub_orgs`). In the current per-fork model that is effectively a compile-time/per-app inclusion; there is no runtime `sub_orgs` flag in `MetaConfig`/`ModuleFlags` in the checked-out apps (see §3.2 — `ModuleFlags` has no `sub_orgs` field).
- How a suborg is **currently selected / passed to the API**: **unknown from local code** (the implementation is in the un-cloned repo). Given the rest of the platform is 100% host-based (§3), the most likely mechanism is base-URL / host selection or a header set in fgea's own api client. **This must be confirmed by cloning `fgea-demo-app` before planning** — flagged as an open item.

> Action for planning: clone `fewatechnologies/fgea-demo-app` and read `lib/features/sub_orgs/*` + its api client to recover the exact selector UX, the suspended-org gate, the badge widget, and (critically) whether it passes the suborg via host or header. This map cannot cite its file:line refs because the repo is absent.

---

## 3. How the app identifies its tenant/host (and where a suborg dimension would go)

### 3.1 Per-client fork (ncda) — compile-time tenant

- **Single source of tenant difference:** `fewaoms_clients_apps/ncda/lib/core/config/tenant_constants.dart`
  - `slug = 'ncda'` (`:7`, informational — logs/FCM topic).
  - `productionTenantBaseUrl = 'https://ncda.fewaoms.com'` (+ staging/dev, `:10-12`) — **all `/api/v1/*` traffic goes to this host.**
  - `centralBaseUrl = 'https://fewaoms.com'` (`:22`) — used for outbound deep-links and the **platform-config endpoint** `GET /api/platform/v1/tenant-config/{slug}` (no-auth, per-tenant mobile-UI choices, `:14-22`).
- **Base-URL resolution:** `core/config/app_configuration.dart:30-46` — `APP_BASE_URL` dart-define override wins, else `TenantConstants.<env>TenantBaseUrl`. This base URL is handed to Dio.
- **Platform config:** `core/platform/platform_config.dart` (`PlatformConfig.fromJson`) + `platform_api_client.dart` fetch `/api/platform/v1/tenant-config/{slug}` on boot — currently only carries `ui.renewal_card_variant` (`:52-61`).

### 3.2 Runtime feature gating (both apps)

- `GET /api/v1/meta/config` → `core/meta/models/meta_config.dart` (`MetaConfig`). Carries org name, locales, `ModuleFlags` (`:75-144`: `cms_pages, app_slider, media_gallery, board_members, founding_members, bulk_sms, certificates, gps_tracking, chats, downloads, press_releases, id_cards, announcement_banner, voting, legal_documents`), `GuestAccessFlags`, `MembershipConfig`, `MarqueeConfig`, `PaymentInfo`.
- **`ModuleFlags` has NO `sub_orgs` / `suborg_capable` field today** — adding suborg awareness means extending `meta/config` (backend) + this model, or reading the suborg set from a new endpoint.

### 3.3 Master white-label — runtime tenant registry

- **Registry (data, not code):** `fewaoms-master/assets/tenants.json` — 50+ tenants, each `{id, slug, displayName, tagline, brandColor, logoAsset, archetype, baseUrls{development,staging,production}, enabledModules}`. Loaded via `packages/oms_core/lib/core/tenant/tenant_registry.dart`.
- **Per-tenant config model:** `packages/oms_core/lib/core/tenant/tenant_config.dart` — `baseUrlFor(env)` (`:75-76`) resolves the host; `source` field (`'asset'|'api'`, `:68-72`) selects the SDUI source.
- **Active tenant:** `packages/oms_core/lib/core/tenant/tenant_context.dart` — `TenantContext.baseUrl` (`:16-19`): `APP_BASE_URL` override else `config.baseUrlFor(environment)`. **This is the single value that points the whole app at a tenant's host.**
- **Selection flow (the pattern a suborg selector mirrors):** `fewaoms-master/lib/master/master_root.dart` — `MasterRoot` → `SelectorApp` (`lib/master/selector_app.dart`, view `lib/master/view/selector_page.dart`) → `_selectOrg` boots the tenant's own `MaterialApp` with its `TenantContext` (`:109-146`); persisted in SharedPreferences (`master.selected_org_id`, `:49`).
- **"Switch organization" hook:** `packages/oms_core/lib/core/tenant/org_switcher.dart` — `OrgSwitcher` InheritedWidget placed above the mounted tenant app; `onSwitch` returns to the selector. **Directly reusable as a "switch sub-org" affordance.**

### 3.4 The HTTP layer — where headers are set (host vs `X-Sub-Org`)

- **One Dio client, one interceptor**, both apps identical:
  - ncda: `fewaoms_clients_apps/ncda/lib/core/api/http_api_client.dart:24-56`.
  - master: `packages/oms_core/lib/core/api/http_api_client.dart:24-57`.
- Request headers set: `Accept: application/json` (`:27`), `Accept-Language: <locale>` (`:28-31`), `Authorization: Bearer <token>` (`:33-45`, skipped for `/auth/login`, `/auth/otp`). **Nothing else.**
- **There is no tenant/suborg header anywhere** — confirmed by grep (`X-Sub-Org|X-Tenant|X-Org` → no matches). Tenant identity is **100% the base URL / Host**.
- **Implication for suborgs:** the interceptor `onRequest` is the single, clean seam to inject an `X-Sub-Org: <slug>` header if a header-based dimension is chosen; base-URL switching needs no code here at all (just a different `baseUrl`). Either approach touches exactly one place.

---

## 4. Recommendation — how mobile should render suborg + master content

Aligns with web spec §12 ("API resolves the suborg from **host** or an explicit **`X-Sub-Org` header**; `HomeFeedService`/`SduiComposer` gain a suborg dimension in cache keys") and §16 ("generalize the `fgea` scaffold into the white-label master app + client apps").

### 4.1 Where to build it
Build the generalized suborg feature in **`fewaoms-master` / `packages/oms_core`**, not in each fork. Client apps inherit it via `oms_core`. Rationale: master already has the runtime selector, org-switch, SDUI, and per-tenant config that suborgs need; per-fork apps would each need a bespoke copy.

### 4.2 Suborg selection mechanism (recommended: host-primary, header-fallback)
Model the suborg as a **second dimension below the tenant**, reusing the tenant-selector machinery:

1. **Primary — host/base-URL switching.** Add an optional active-suborg to `TenantContext` (e.g. `SubOrgContext{slug, host, status, layoutKey}`) and have `TenantContext.baseUrl` resolve to the **suborg's nested subdomain (`<suborg>.<tenant>.fewaoms.com`) or its custom domain** when a suborg is active, else the tenant host. This matches the backend's `IdentifySubOrg` full-host resolution (spec §5.2) and needs **zero header changes** — the existing host-based auth/session model (and the `SESSION_DOMAIN=null` safeguard from the 2026-05-14 incident) keeps working.
2. **Fallback — `X-Sub-Org: <slug>` header.** For flows where the base host is shared (e.g. an authenticated member browsing across suborgs without a domain switch), inject `X-Sub-Org` in the **one** `HttpApiClient` `onRequest` interceptor (ncda `:24-56` / master `:24-57`), read from a request-scoped active-suborg holder. Backend already plans to honor this (spec §12).
   - Pick **one** as canonical per screen to avoid ambiguity; host-primary is cleaner and reuses more.
3. **Selector UX** — mirror the org selector: a `SubOrgSelectorPage` analogous to `SelectorApp`/`selector_page.dart`, fed by the tenant's suborg list. Reuse `OrgSwitcher` (`org_switcher.dart`) as the "switch sub-org" affordance. Persist the active suborg like `master.selected_org_id` (`master_root.dart:49`).

### 4.3 API changes the app depends on (backend must ship)
- **Suborg discovery:** a list endpoint for a tenant's suborgs (`{slug, name_en/ne, status, host, layout_key, logo}`) so the picker can render — new. (Web spec has the `sub_orgs` table but no mobile list endpoint named yet.)
- **`GET /api/v1/app/home`** must return the **suborg-scoped** feed when the suborg is identified (host or `X-Sub-Org`), with `HomeNavigationFlags` reflecting the suborg's modules, and **master-broadcast items marked** (add an `owner`/`is_master`/`share_scope` flag to feed items + list rows) so the app can render the **master-broadcast badge**.
- **SDUI:** `GET /api/v1/app/screen/{screen}` + `/api/v1/app/nav` (`http_sdui_source.dart:23-36`) gain a suborg dimension (the suborg's `sdui_layout_key`, spec §4.1) — pass suborg via host/header; layout may still come as `?layout=`.
- **Content lists** (`/api/v1/notices`, `/api/v1/news`, `/api/v1/events`, `/api/v1/press-releases`, …) return suborg-scoped + broadcast-down results per `ContentSharingGate` (spec §6). The app needs a per-item owner flag to badge master content.
- **`GET /api/v1/meta/config`** — extend so the app knows suborgs are enabled and which modules the active suborg runs (new `sub_orgs` block / `suborg_capable`), since `ModuleFlags` has no such field today.

### 4.4 Client-side changes required (concrete)
- **Cache keys / ETag must gain a suborg dimension.** `home_feed_repository.dart` stores the ETag under a single global key `'home_feed.etag'` (ncda `:36`). With suborgs, switching suborg would send a stale `If-None-Match` and the app could **render another suborg's cached feed on a 304**. Fix: key the ETag (and any content caches) by `tenant+suborg`. This is the mobile mirror of the web spec's "suborg dimension in `versionHash()`/cache keys" (§13).
- **Suborg context propagation** — a small holder (BLoC/Inherited) for the active suborg, read by (a) `TenantContext.baseUrl`, (b) the Dio interceptor (for `X-Sub-Org`), (c) SDUI cubit (layout key), (d) cache-key builders.
- **New widgets / states:**
  - `SubOrgSelectorPage` (+ cubit) — reuse selector styling.
  - **Suspended-org screen** — gate rendering when active suborg `status = suspended` (backend returns suspended state; app shows the screen instead of content).
  - **Master-broadcast badge** — a small badge widget on cards/sections where `is_master`/`owner == master`. Slots into the existing content widgets (`notice_card.dart`, news/press cards, `home_latest_*` sections) and SDUI item widgets (`sdui_update_list`, `sdui_content_rail`).
- **Deep links** — `notification_router.dart` (deep-link resolver) must resolve notice/news deep links **within the active suborg host** (spec §12). Verify the router picks up the suborg dimension.
- **Registration / payments** — per-suborg registration + payment (spec problem statement): the membership-application flow (`features/membership_application/*`) and payment block (`MetaConfig.payment`, `meta_config.dart:302-368`) must be fetched/submitted in the active suborg context (host/header), so an applicant joins the right suborg. Payment QR/details come from the suborg's `meta/config`.

### 4.5 Widgets that change vs stay
- **Change:** `TenantContext` (+ new `SubOrgContext`), `HttpApiClient` interceptor (optional `X-Sub-Org`), `home_feed_repository` (suborg cache key), `SduiScreenCubit` wiring in `layout_home_pages.dart` (suborg layout key), content cards (badge), deep-link router, membership-application + payment fetch.
- **New:** suborg selector page + cubit, suspended-org screen, master-broadcast badge, suborg-list repository, active-suborg holder.
- **Unchanged:** the `/api/v1/*` **call sites and models** (Notice/News/Event/etc.) — they keep working; only the host/header they run under and the per-item badge flag change. The SDUI widget registry and section widgets are reused as-is.

### 4.6 Sequencing note
The backend suborg work is phased P0→P4 with **mobile in P4** (spec §15). Before mobile planning, **(1) clone `fgea-demo-app`** to recover the real scaffold (§2 open item), and **(2) confirm** whether the backend will resolve suborgs primarily by host or header for the app's main flows — that single decision drives whether §4.2 leans on base-URL switching or the interceptor header.

---

## 5. Key file index (for the planner)

**ncda (deployed reference):**
- Home feed: `fewaoms_clients_apps/ncda/lib/features/home/data/home_feed_repository.dart` (`/api/v1/app/home`), model `…/home/models/home_feed.dart`.
- Content endpoints: `…/features/content/data/content_repository.dart`.
- Tenant identity: `…/core/config/tenant_constants.dart`, `…/core/config/app_configuration.dart`.
- Meta/config + module flags: `…/core/meta/models/meta_config.dart`.
- HTTP client / headers: `…/core/api/http_api_client.dart` (interceptor `:24-56`).
- Platform config: `…/core/platform/platform_config.dart` (`/api/platform/v1/tenant-config/{slug}`).

**master (`fewaoms-master`) + `oms_core`:**
- Org registry/selector: `assets/tenants.json`, `assets/layouts.json`, `lib/master/master_root.dart`, `lib/master/selector_app.dart`, `lib/master/org_descriptor.dart`.
- Tenant core: `packages/oms_core/lib/core/tenant/{tenant_config,tenant_context,tenant_registry,org_switcher}.dart`.
- SDUI: `packages/oms_core/lib/core/sdui/{sdui_source,http_sdui_source,sdui_source_factory,sdui_screen_cubit,sdui_screen_view,sdui_models,sdui_widget_registry}.dart`; fixtures `assets/sdui/<layout>/{home,nav}.json`.
- Layout resolver: `packages/oms_core/lib/core/layout/data/asset_layout_resolver.dart`.
- SDUI home wiring: `packages/oms_core/lib/features/home/view/layout_home_pages.dart`; SDUI home widgets `…/features/home/sdui/`.
- Same content repository/endpoints as ncda: `packages/oms_core/lib/features/content/data/content_repository.dart`.
- HTTP client / headers: `packages/oms_core/lib/core/api/http_api_client.dart` (interceptor `:24-57`).

**Docs:**
- Web design spec: `web/docs/superpowers/specs/2026-07-03-sub-organizations-design.md` (§12 mobile, §16 extension map).
- fgea scaffold inventory (external repo): `fewaoms_clients_apps/sanakishan/docs/extrafeatures.md:100-129` (also in `gothpada`/`janauttahan`).

**Not present locally (must clone before planning):** `fewatechnologies/fgea-demo-app` — holds `lib/features/sub_orgs/*` (org picker, suspended-org screen, master-broadcast badge, sub-org selector) and its api client.
