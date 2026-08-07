# Dynamic i18n & Terminology System — Master Plan

Base: `origin/main` @ 55f14d39 · Branch: `feature/dynamic-i18n` · Flag: `dynamic_i18n`

## Locked decisions
- **Content data**: JSON-per-field (`title = {"en":…,"ne":…}`) + STORED generated columns for indexing active locales. Adding language #4/#5 = zero ALTER on content tables.
- **Terminology override scope**: EVERY string overridable per tenant.
- **Rollout**: incremental behind `dynamic_i18n` flag; file/ARB parity kept throughout; apps support old (bundled ARB) + new (API) simultaneously.
- **Languages**: 5 slots. Seeded `en` (default) → `ne` → `ko` → 2 reserved. Superadmin-controlled registry is the single source of truth.

## Three layers (do not conflate)
- **A — UI terminology**: DB key→value, `translations(scope[master|tenant], tenant_id, locale, group, key, value, version)`. Custom Laravel loader merges DB **over** existing `lang/*.php`. Fallback: tenant → master(locale) → master(en) → key. Cached per (tenant, locale); `version` int busts web+app caches.
- **B — Content data**: JSON-per-field + generated columns via `HasTranslatableJson` trait.
- **C — Forms/apps**: renderer loops ACTIVE languages → one input per locale; apps fetch `GET /api/i18n/{locale}?tenant=&v=` (ETag) with ARB fallback.

## Registry (single source of truth)
`languages(code, name, native_name, is_active, is_default, sort)` — central DB, superadmin CRUD. Drives Settings::supportedLocales(), form rendering, active generated columns, app API.

## Phases & dependencies
- **P0 Bootstrap** (both worktrees runnable): per-worktree `.env` with SEPARATE DB names (`fewaoms_central_i18n`, `fewaoms_central_testbed`) so they don't collide with the main dev DB; composer/npm install; key:generate; migrate+seed. — SEQUENTIAL, do first.
- **P1 Foundation** (SEQUENTIAL, single-thread): languages table+model+seeder; translations table; custom translation loader + fallback + cache; `dynamic_i18n` flag; Settings reads registry.
- **P2 Admin UIs** (after P1): superadmin manage-languages + edit-master + import-lang-files-to-master command (67 groups); tenant override-any-key UI; version bump on save.
- **P3 Content (Layer B)** — FAN-OUT: `HasTranslatableJson` trait + migration pattern; reference impl on News; then 1 subagent per content model (News, Event, Service, Download, MediaAlbum, PriceItem, Alert, Notice, PressRelease, Fundraiser, …).
- **P4 Forms (Layer C)** (after P1): Form/FormField renderer per-locale tabs + per-locale validation.
- **P5 App dual-mode** — FAN-OUT: API endpoint + versioning; shared Dart package `fewaoms_i18n` (ARB fallback + remote fetch + cache + flag); then 1 subagent per app (damaru, ncda, janauttahan, mumchoice, rolpali, sanakishan, fngsgja, fewaoms_clients_lak).
- **P6 Testbed (wt-testbed, PARALLEL from start)**: Valet wildcard `*.fewaoms.test`; `tenants:seed-testbed` command (N tenants w/ subdomains); PHPUnit (Host-header tenancy, CI) + Puppeteer (real subdomains, browser) suites; i18n parity tests (flag off==files, flag on==DB).

## Parallelization map
- Sequential spine: P0 → P1 → (P2, P4).
- Massive fan-out: P3 (per content model ~15), P5 (per app ×8), P2 import (per lang group ×67 verification), P6 (independent track).
- Every subagent: keep `dynamic_i18n` flag OFF as default → zero behavior change until parity verified.
