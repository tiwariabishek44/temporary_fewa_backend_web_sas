# Theme & Layout Revamp — Master Log

**Branch:** `feature/theme-layout-revamp`
**Worktree:** `web/.worktrees/feature-theme-layout-revamp/`
**Base:** `main @ b7894c9` (synced with `production`)
**Started:** 2026-05-26

This is the running log for the foundational theme + layout overhaul. Each user
directive becomes a numbered round below. Each round captures: the ask, what
got built, the commits, the deployment, and the verification result.

---

## Workflow per round

1. User describes the next chunk (theme rule, UI piece, layout change, etc.).
2. Round entry added below with the verbatim ask + an implementation plan.
3. Build — solo or parallel subagents depending on isolation.
4. Commit on this branch with explicit paths only (per global git rule).
5. Merge to `main` (resolve conflicts if any).
6. FF-only sync `production` → `main`, push `production` to trigger deploy.
7. Watch deploy, then verify on real prod (chrome-devtools-mcp) on the
   tenant being changed.
8. Round entry closed with the merge SHA, deploy timestamp, and verification
   notes. Loop.

---

## Current architecture snapshot (frozen 2026-05-26)

Recorded so future rounds can reason without re-exploring. Update only when
foundational pieces change.

### Theme engine
- **Palettes:** `app/Support/Theme/ColorPalette.php` — 11 hardcoded palettes
  (`ocean-blue`, `forest-green`, `royal-purple`, `warm-sunset`, `rose-pink`,
  `slate-neutral`, `crimson-red`, `teal`, `golden-amber`, `vibrant-blue`,
  `midnight-navy`) + fixed `STATUS_COLORS` (success/warning/danger).
- **Per-palette tokens:** `primary, secondary, accent, text, text_muted,
  background, surface, border, topbar_background, footer_background`.
- **Persistence:** `ThemeSetting` model (tenant DB), key `theme.palette`.
- **Read path:** `Theme::colors()` → 10-min Redis cache, tenant-scoped.
- **Injection:** `App\Http\Middleware\InjectThemeVariables` — string-replaces
  `</head>` with `<style id="theme-variables">:root{--color-*:#hex}</style>`.
- **Tailwind:** v4 (no `tailwind.config.js`). `resources/css/app.css` declares
  tokens in `@theme {…}` with `var(--color-*, fallback)`. Generates classes
  like `text-text`, `bg-brand-primary`, `border-border`.
- **Hard rules:** no `dark:` variants, sharp edges, tokens only (no
  `text-gray-700` etc. on admin pages).

### Layouts
| File | Scope |
|---|---|
| `resources/views/layouts/dashboard.blade.php` | Tenant admin + user (sidebar 250px / 73px collapsed, topbar 65px, nav inline PHP array) |
| `resources/views/layouts/superadmin-dashboard.blade.php` | Central superadmin (no tenant theming) |
| `resources/views/layouts/public.blade.php` | Tenant public site (MenuBuilder-driven nav) |

### Admin theme settings UI
- `resources/views/livewire/admin/settings/theme-settings-form.blade.php` —
  tenants can change logo/favicon/navbar variant/marquee; **palette is locked**
  ("managed centrally by platform operator").

### Public menu builder
- `app/Livewire/Admin/Cms/MenuBuilder.php` + SortableJS.
- Persists to `AppSetting` key `cms.menu_config`.
- Drives `components/public/navigation.blade.php` and
  `components/public/mobile-bottom-nav.blade.php`.

### Operational constraints (from memory)
- `^~ /tenancy/assets/` nginx block must beat the image regex.
- `SESSION_DOMAIN` stays `null` (cross-tenant cookie bypass otherwise).
- `opcache.validate_timestamps=Off` on vps_main → blade/php changes won't
  take effect after deploy without `opcache_reset()` or container recreate.
- `production → main` sync uses `git merge --ff-only origin/production`, not
  the GitHub merge UI.
- Push `production` triggers GH actions-runner deploy automatically.
- Always stage explicit paths on commit; never `git add -A` / `git add .`.
- Verify branch with chained check before every commit (global rule).

---

## Round log

### Round 1 — Fixed-pages catalog + Menu pane in Superadmin Theme tab

**Received:** 2026-05-26
**Status:** built, awaiting prod verification

**Verbatim ask:**
> In the themes of the superadmin, after the page sections, home and about
> and so on, i want the list of all pages fixed ones and the section layouts
> will also be available and the placeholder not list cards with active and
> the available types. Tell me what I asked and if any questions can ask.

Follow-up (q&a):
- Page set: **home, about, contact** plus a new **"menu"** chip beside them.
  Menu variants are selectable by superadmin only; menu *content* stays in
  the tenant Menu Builder.
- Placeholder content: **section keys** for pages without alternates.
- Source of truth: **clean, single-source, fast for dev and render** — picked
  one config file per concept (no DB enums, no route reflection).

**Decisions:**
- Page section manifest stays in `config/home_sections.php`. `contact` added
  there with three keys (`banner`, `form`, `info`), all on `['default']` only,
  so the editor renders a read-only placeholder for it.
- Menu variants get their own catalog at `config/menu_variants.php` (slug ⇒
  `{label, description}`). The superadmin Theme tab discovers entries from
  this file; the public `Navigation` view-component validates the stored
  `theme.navbar_variant` against it; tenant admin renders this read-only.
- "Menu" lives in the same chip row as page chips but separated by a thin
  vertical divider — `setPane()` routes to either a page slug or the literal
  `'menu'`.
- Per page, an editor or a placeholder is chosen by precomputed
  `$pageHasVariants[page]` = true iff any section key has >1 variants. Pages
  with only `['default']` everywhere render the placeholder (section-key
  pills, no controls, no Save button).

**Files changed:**
| Path | Kind |
|---|---|
| `config/menu_variants.php` | new — variant catalog (classic/centered/compact) |
| `config/home_sections.php` | +contact entry |
| `app/Livewire/Superadmin/Tenants/TenantDetail.php` | +`activePane`, `menuVariant`, `setPane()`, `loadMenuPane()`, `selectMenuVariant()`, `pageHasVariants` payload |
| `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` | Theme-tab chip row split into page-chips ⏐ Menu chip; 3-way conditional content (menu picker / section editor / placeholder pills) |
| `app/Livewire/Admin/Settings/ThemeSettingsForm.php` | removed `navbarVariant` validation + persist (display-only now) |
| `resources/views/livewire/admin/settings/theme-settings-form.blade.php` | replaced radio cards with a read-only "managed centrally" info card mirroring the palette lock pattern |
| `app/View/Components/Public/Navigation.php` | variant allow-list now derived from `config/menu_variants.php` with safe fallback |

**Storage pattern:** `ThemeSetting::query()->updateOrCreate(['key' => 'theme.navbar_variant'], […])` + `Theme::clear()`, matching the existing tenant ThemeSettingsForm flow.

**Merge / deploy:**
- Rebased onto `origin/main` (added 2 commits ahead: docs setup + Round 1 feat).
- Force-fast-forwarded `origin/main` and `origin/production` to `431c770`.
- GH actions-runner deploy `26444333937` — success, 3m32s.

**Verification (real prod, fewaoms.com + ncda.fewaoms.com):**
- ✅ Superadmin → Tenants → NCDA → Theme tab: page chips `home / about / contact`,
  vertical divider, then a `Menu` chip with `ph-list` icon.
- ✅ Home pane renders the existing editor (9 sections, reorder + variant
  select + visibility toggle, Save Layout button visible).
- ✅ About pane renders the read-only placeholder (5 section-key pills,
  zero `<select>`s, no Save button, hint text "This page has no alternate
  section layouts yet…").
- ✅ Contact pane renders the same placeholder UI (3 pills: Banner / Form / Info).
- ✅ Menu pane renders the variant picker (3 cards: Classic / Centered / Compact
  with descriptions), hint text "Variant content (menu items, labels) is
  managed by the tenant via CMS → Menu Builder…", no Save Layout button.
- ✅ Clicking Centered → flash "Menu variant updated.", border-brand-primary
  highlight moves to Centered, survives full page reload (read back the
  same value).
- ✅ ncda.fewaoms.com/admin/settings/theme: navbar variant section is a
  read-only info card mirroring the palette lock; zero `<input type="radio">`
  for navbar; current variant (Centered) displayed correctly.
- ✅ NCDA restored to Classic at end of session.

**Polish follow-up** (same round, second commit):
- Added `settings.theme.help.navbar_managed_centrally` to `lang/en/settings.php`
  and `lang/ne/settings.php` (caught literal key showing on tenant view).
- Repointed the blade to the under-`help.` key path to match the existing
  `palette_managed_centrally` pattern.

---

### Round 2 — Menu as own tab + underline page tabs + variant cards w/ screenshots

**Received:** 2026-05-26
**Status:** building

**Verbatim ask:**
> 1. Menu tabs will be separate tabs aside of themes and in options, actual
>    render per row one menu of that tenants or demo if actual is hard, not
>    just text
> 2. the tabs of the page home about and contact will be separate from the
>    main page section div and underline based when active
> 3. for home, or other pages, the name of the section like banner it will
>    have available options in cards with screenshot and active chip and save
>    button active on change
> 4. for screenshot, use the actual render of that section and then update,
>    and if not available placeholder skeleton and while adding each variants,
>    take screenshot and for that size needed, add screenshot there and add
>    to some markdown files so, later while adding to we can see that not
>    current type of section with lists as product cards, with screenshot as
>    preview and name need more rework

**Decisions:**
- **Menu** moves to a tenant-detail-level tab (alongside Theme, Mobile UI,
  Domains, etc.), removed from inside the Theme tab's chip row.
- **Page tabs** (home / about / contact) come OUT of the Page Sections card
  header and sit above it as an underline tab row (active = bottom border
  in brand color, not the chip bg). Mirrors the existing top-level tabs.
- **Section editor** stops being a list of product-card-style rows with a
  variant `<select>`. Instead, each section becomes a labeled GROUP:
    Section name + visibility/reorder controls
    Horizontal card grid: one card per variant with screenshot + name +
    active highlight
  Click a variant card → marks section dirty (local state).
- **Save Layout** button is disabled until something is dirty.
- **Screenshot strategy:** static PNGs committed to
  `public/images/theme-previews/{menu,sections/<page>/<key>}/{variant}.png`.
  Resolved by a single helper `App\Support\Theme\VariantPreview::for(...)` —
  returns the asset URL if the file exists, else null. The blade renders an
  `<img>` if URL or a CSS skeleton placeholder otherwise.
- **Today's captures:** Menu (classic/centered/compact) — captured live from
  ncda.fewaoms.com via Playwright as part of this round. Section variants
  ship with skeleton fallback only; future rounds capture them when the
  matching variant blade ships.
- **Convention doc:** `docs/theme/variant-screenshots.md` documents file
  paths, dimensions, and the capture workflow so future contributors land
  screenshots alongside their variant blades.

**Implementation plan:**
1. Image dir bootstrap + `VariantPreview` helper + convention markdown.
2. Capture menu variant screenshots (3 PNGs).
3. Subagent: refactor TenantDetail Livewire + tenant-detail.blade.php
    - Promote Menu to top-level tab
    - Underline page tabs separated above Page Sections card
    - Variant-card grid per section (replaces select/visible/reorder row UI)
    - Dirty-state Save button
4. Commit, push, deploy, verify, close.

**Merge / deploy:**

- Code shipped to `origin/main` and `origin/production` at `14779f4`
  (`1848a75` feat + `04555b2` section preview + `14779f4` doc).
- GitHub Actions degraded (10:57Z → major_outage by 11:19Z) but **the
  self-hosted runner on vps_main picked up the push job at 10:30 and
  finished the deploy at 11:19** right before the API broke. The build
  image is `prod-1779794176`, container `fewaoms-app` has `mtime
  11:12Z` for the Round 2 files. `DEPLOYED_AT.txt` = `2026-05-26T17:04:44+05:45`
  (11:19Z). The deploy was effectively invisible in `gh run list` but
  the artifacts on the box prove it succeeded.
- Verified live by direct SSH (`ssh vps_main`):
  - `app/Support/Theme/VariantPreview.php` present.
  - `config/menu_variants.php` present.
  - `public/images/theme-previews/menu/{classic,centered,compact}.png` present.
  - `public/images/theme-previews/sections/home/banner/default.png` present.
  - `TenantDetail.php` contains `$sectionsDirty`.
  - Blade has `menu => Menu` in the tabs array and uses `setThemePage`
    (no `setPane`).

**Verification (real prod via Playwright, fewaoms.com superadmin):**

- ✅ Top-level tabs include `Menu` between Theme and Domains. Deep-link
  `?tab=menu` activates it (border-brand-primary on the tab).
- ✅ Menu pane: 3 cards (Classic / Centered / Compact), all 3 with real
  preview PNGs (no skeleton fallback). Active card has the brand-color
  "Active" pill. Hint mentions "managed by the tenant via CMS → Menu
  Builder".
- ✅ Theme tab: page tabs (home / about / contact) sit in their own
  underline tab bar above the Page Sections card, using
  `border-b-2 border-brand-primary` on the active tab. The Menu chip is
  gone from the Page Sections card header.
- ✅ Home page: section editor rebuilt as per-section blocks. Banner
  section block shows three variant cards — `default` with the real
  1440×576 PNG and an Active pill, `split` and `overlay-card` with the
  gradient skeleton fallback (no PNG committed yet, per design).
- ✅ Save Layout button: starts `disabled` with title "No changes".
  Clicking the `split` variant card flips it to enabled with title
  "Save pending changes" and moves the Active pill to `split`. A full
  page reload + Retry load discards the in-memory dirty state — Save
  returns to disabled, `default` is re-active.
- ✅ About page: placeholder branch still renders (5 section-key pills:
  Banner / Story / Mottos / Values / Faqs, zero editor buttons, no Save).

**Outstanding:**
- Section variant screenshot backfill for 27 home + 4 about variants that
  ship blade files but no PNG yet. Skeleton fallback works correctly in
  the meantime; backfill is a future-round chore per
  `docs/theme/variant-screenshots.md`.

Round 2 closed at `14779f4`.

---

### Round 3 — Menu live HTML render + section screenshot backfill

**Received:** 2026-05-26
**Status:** building

**Verbatim ask:**
> 1. in menu i need actual html render not links but ui that will look same,
>    not ss, need workout on that
> 2. in themes, page section no ss seen except for one, i need for all, also
>    you added banner for the home page only i need for about and contacts
>    section also same

**Decisions:**
- **Menu picker swaps PNGs for the actual variant blade rendered inline.** No
  iframes, no screenshots. Each card renders the real
  `components.public.navigation-{slug}` partial inside a fixed-aspect frame
  with a CSS `transform: scale()` so the 1440-wide navbar fits the ~340px
  card. Stickiness and high z-indexes are neutralized inside the frame. The
  preview reads tenant theme (palette, logo, org name) via `$tenant->run()`
  so the navbar mirrors the real tenant look; nav items are a fixed sample
  set (`Home / About / News / Members / Contact`) so we never depend on the
  tenant's CMS menu config for the preview.
- **VariantPreview::forMenu is removed** along with the 3 menu PNGs.
  `VariantPreview::forSection` stays — section picker still uses static PNGs.
- **Every section partial gets a `data-section="<key>"` attribute** on its
  top-level element. This makes Playwright capture deterministic and
  matches the convention I documented in Round 2.
- **Contact section manifest reconciled to page reality**:
  `config/home_sections.php['contact']` switches from `banner/form/info` to
  `banner/content` since `resources/views/public/contact.blade.php` is a
  monolithic page with exactly two natural sections (hero + body grid). No
  deeper refactor.
- **Screenshot backfill**: capture all home variants (banner had `default`
  only — adding 26 more), all 5 about variants (`default` per section), and
  both contact sections. Total ~33 new PNGs.

**Implementation plan:**
1. Subagent A (in flight): inline-HTML menu render via new
   `<x-superadmin.menu-variant-preview>` component + delete menu PNGs +
   prune `VariantPreview::forMenu`.
2. Subagent B (in flight): add `data-section="<key>"` to every section
   blade + reconcile contact config to `banner/content`.
3. After both land, batch capture via SSH+tinker to set tenant overlays +
   Playwright to clip each section per-page-visit. Restore defaults at end.
4. Commit, push, deploy (SSH redeploy if GH still degraded), verify on
   prod, close.

**Merge / deploy:**

- Round shipped over 5 commits — the feat (data-section + menu live render),
  the 34-PNG backfill, an eager-load fix for `?tab=menu` deep-link, a
  `$data`→`$payload` rename to dodge a name clash with
  `Illuminate\View\Component`, and a placeholder-branch refactor that puts
  default-only sections (about/contact) on the same screenshot grid as
  multi-variant pages.
- All five rolled out via manual VPS deploy (`SRC_DIR=src
  ./scripts/build-and-deploy.sh`) because GitHub Actions stayed in
  `major_outage` for this entire round. Each redeploy took ~3m32s on the
  self-hosted runner box; the deploy script handles snapshot, container
  recreate, migrate, opcache-clear via container restart, and smoke
  `https://fewaoms.com/up`.
- Final SHA on `origin/{main,production}`: `ab78aa8`.
- Live container: `prod-1779798715` (built 2026-05-26 18:21+05:45).

**Verification (real prod via Playwright):**
- ✅ Superadmin → Tenants → NCDA → Menu tab: 3 cards, each rendering the
  real `navigation-{classic,centered,compact}` partial inside a scaled
  frame. `<header>` element present in every card; topbar background-color
  pulled from tenant palette; menu links inert (pointer-events neutralized);
  Classic is the Active card (border + pill).
- ✅ Theme tab → Home pane: 28 variant cards across 9 sections, every
  card backed by a real PNG (zero skeletons). Active variant per section
  has the brand-color "Active" pill.
- ✅ Theme tab → About pane: 5 cards (banner / story / mottos / values /
  faqs), each showing its captured default screenshot.
- ✅ Theme tab → Contact pane: 2 cards (banner / content) with real PNGs.
- ✅ Page tabs are underline-style; Menu sits as its own top-level tab
  (alongside Theme); the Page Sections card no longer carries the Menu
  chip.
- ✅ NCDA tenant theme overlay restored to defaults at the end of the
  screenshot batch.

**Files added:**
- `app/View/Components/Superadmin/MenuVariantPreview.php` — frame component.
- `resources/views/components/superadmin/menu-variant-preview.blade.php` —
  scaled-frame markup with scoped CSS + ResizeObserver JS.
- 34 PNGs under `public/images/theme-previews/sections/{home,about,contact}/`.

**Files changed:**
- `app/Livewire/Superadmin/Tenants/TenantDetail.php` — `$menuPreviewData`
  payload built in tenant context, eager-loaded on deep-link.
- `app/Support/Theme/VariantPreview.php` — `forMenu()` + `MENU_DIR` removed.
- `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` —
  Menu tab cards use the live-render component; placeholder branch
  upgraded to the same screenshot grid as the multi-variant branch.
- `config/home_sections.php` — `contact` reconciled from `banner/form/info`
  to `banner/content` to match the actual page structure.
- 35 section partials gain `data-section="<key>"` for deterministic
  Playwright captures.
- `docs/theme/variant-screenshots.md` — menu section dropped (live render
  now), section-variant capture workflow retained.

**Files removed:**
- `public/images/theme-previews/menu/{classic,centered,compact}.png` — the
  menu picker no longer uses static images.

Round 3 closed at `ab78aa8`.

(Use this space for things noticed during a round that are out of scope but
worth not losing.)
