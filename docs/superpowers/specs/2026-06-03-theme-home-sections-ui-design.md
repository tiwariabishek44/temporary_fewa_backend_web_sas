# Theme Home-Section UI Optimization — Design Spec

**Date:** 2026-06-03
**Branch:** `feature/theme-home-sections-ui` (worktree `web/.worktrees/theme-home-sections-ui`)
**Owner:** main agent (orchestrator) → 3 parallel implementer subagents
**Scope:** Public homepage section variants + superadmin theme "Display Config" + news/notices marquee. **Web/Livewire/Blade only — no `/api/v1/*` changes** (API-tester sync N/A).

## Reference images (read them — they are the source of truth for look)

All under `/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/temp-assets/ui-updates/`:
- `welcome_card.png` — Req 1 (gold full-width welcome banner)
- `mission_vision.png` — Req 2 (Vision/Mission/Objectives fixed-height cards + "View more")
- `news_notices.png` — Req 3 (news/notices/downloads image cards)
- `download_app.png` — Req 4 (white full-width mobile-download, portrait phone 2:3)
- `sliding-news-and-notices.png` — Req 5 (marquee under navbar, "Latest News" badge)

## Architecture recap (the engine you are extending)

- **Manifest:** `config/home_sections.php` — `'home' => ['section' => ['variant-1', ...]]`. **First slug = default.** Array order = render order.
- **Variant partials:** `resources/views/public/home/sections/{section}/{variant}.blade.php`.
- **Per-tenant choice:** AppSetting key `theme.sections.home` = JSON `[{key,visible,order,variant}]`, resolved by `App\Support\Theme\PageSectionLayout::resolve('home')`.
- **Homepage controller:** `app/Http/Controllers/Web/PublicHomeController.php` assembles `$sections` + data (news, notices, downloads, events, CMS `$home`). Variants receive the same data the existing `default` variant uses — read the existing `default.blade.php` of each section to learn the exact variable shapes before writing a new variant.
- **Marquee:** `resources/views/components/public/news-ticker.blade.php` + `app/View/Components/Public/NewsTicker.php` + `app/Services/PublicSite/TickerService.php`. Rendered in `resources/views/layouts/public.blade.php` right below `<x-public.navigation/>`. Gated by `theme.marquee.enabled`; colors `theme.marquee.background_hex` / `theme.marquee.text_hex`.
- **Superadmin theme tab:** `app/Livewire/Superadmin/Tenants/TenantDetail.php` + `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php`. Writes tenant settings via `$tenant->run(...)`. Existing patterns: `selectThemePalette`, `selectLogoRatio`, `setSectionVariant`, `saveThemeSections`.
- **Settings API:** read via `App\Support\Theme\Theme::get()` / `App\Support\Settings\Settings::getBool()`; write via `AppSetting::updateValue(key, ...)` or `ThemeSetting::updateOrCreate(...)` inside `$tenant->run()`, then flush cache. Follow the existing marquee/palette code exactly.

## Hard conventions (every implementer)

1. **Bilingual.** All user-facing strings via `__('...')` lang keys with `_en`/`_ne` entries, OR localized model accessors (`localizedTitle($locale)`, etc.). Never hardcode English-only copy. Add lang keys to the same files existing ticker/home keys live in (`lang/en/*.php`, `lang/ne/*.php` — grep for `ticker.label`, `home.sections`).
2. **Design tokens, not raw hex.** Use existing brand tokens / CSS vars (`brand-primary`, `hero-gradient`, the gold→blue gradient-underline utility used by other section headings — grep existing variants for it). The gold accent must come from theme config so it re-skins per tenant.
3. **No new PHP classes.** Only new **Blade** files + edits to existing PHP. (Hardlinked vendor → adding classes would need `dump-autoload`, which is FORBIDDEN here — it would repoint the shared autoloader. Avoid entirely.)
4. **Interactivity = Alpine.js** (already in the stack; used elsewhere). No new JS bundles.
5. **Match surrounding style.** Read sibling variants / the existing theme-tab blade and mirror spacing, classes, comment density.
6. **Accessibility.** Expand toggles get `aria-expanded`/`aria-controls`; marquee respects `prefers-reduced-motion` (already handled — keep it).
7. **Tests.** Write targeted tests (see each task). Do **not** run DB-backed tests during the parallel phase (shared test DB) — run `php -l` on changed PHP and `vendor/bin/pint --test <paths>`; the orchestrator runs the consolidated DB test pass after the barrier.
8. **Commit hygiene.** Implementers DO NOT commit. Leave changes in the working tree; the orchestrator stages explicit paths and commits after review.

---

## Req 1 — Welcome: gold full-width banner (new default)  [Agent A]

**Look (`welcome_card.png`):** edge-to-edge gold/amber band. Centered: tiny uppercase tracked eyebrow `WELCOME TO`, then the association/organization name in large white serif/display type. Visually it sits directly under the banner section above it (full width, no side gutters).

**Build:**
- New file `resources/views/public/home/sections/welcome/banner-gold.blade.php`.
- Manifest: `'welcome' => ['banner-gold', 'default', 'centered', 'banner-strip']` (banner-gold **first** = new default).
- Data: reuse whatever the existing `welcome/default.blade.php` reads for the org/welcome title (CMS `$home['welcome']` or org name setting — verify). Eyebrow text `WELCOME TO` is a bilingual lang key (e.g. `home.welcome.eyebrow`).
- Full-bleed: span the full viewport width (the section wrapper should not be constrained by the page max-width container — check how `banner-strip` or banner achieves full width).
- Background from theme (gold). Prefer the brand/marquee gold token so it matches; fall back to a tasteful gradient if no token. Keep readable contrast.

**DoD:** New variant renders with org name; is the manifest default; bilingual eyebrow; full-width; `php -l` + pint clean. Add/extend a test asserting `config('home_sections.home.welcome')[0] === 'banner-gold'` and the partial file exists.

## Req 3 — News/Notices/Downloads: one combined card+image variant  [Agent A]

**Look (`news_notices.png`):** rows of 4 image cards. Each card: top image (≈16:9), then title (2-line clamp), then a small date, on white with subtle border/shadow + hover lift. Section has a heading per group with a "view all →" link: **Latest News** (news), **Press Releases** (notices). Add a **Downloads** group in the same card style (image/icon + title + date + download link).

**Build:**
- New file `resources/views/public/home/sections/news_grid/cards.blade.php`.
- Manifest: `'news_grid' => ['default', 'two-column', 'list', 'cards']`.
- Data: news, notices, downloads already passed to the news_grid section — read `news_grid/default.blade.php` to confirm variable names (`$latestNews`/`$latestNotices`/`$latestDownloads` or via `$home`). For images: use a featured/cover image field if the model exposes one; otherwise a branded placeholder (reuse any existing placeholder partial). **You may add an `image_url` to the mapped arrays in `PublicHomeController` if the source data has an image column** — verify columns on `News`/`Notice`/`Download` first; if none exist, render the placeholder and do NOT invent a migration.
- "View all" links point to existing routes (news index, notices index, downloads index — grep route names).
- 2-line title clamp (`line-clamp-2`), localized title + date (use the app's Nepali-aware date helper if the default variant does).

**DoD:** Renders 3 card groups (news, notices, downloads) with images-or-placeholder; bilingual; responsive grid (1/2/4 cols). Test asserting `'cards'` is in the `news_grid` manifest list and the partial exists.

> Agent A solely owns `config/home_sections.php` and `PublicHomeController.php` to avoid write races.

---

## Req 2 — Vision/Mission/Objectives: fixed-height cards + inline "View more"  [Agent B]

**Look (`mission_vision.png`):** heading "Vision, Mission & Objectives" + gold→blue gradient underline. 3 white cards, each: circular light-gold icon badge (eye / flag / check-circle), bold title, body text truncated at a **fixed card height**, gold "**View more ⌄**" at bottom.

**Build:**
- Modify `resources/views/public/home/sections/vision/cards.blade.php` (the existing `cards` variant) — do not add a new slug.
- Equal fixed-height cards (e.g. `min-h-[...]` + clamped body via `line-clamp-[n]`). Alpine `x-data="{ open:false }"`: collapsed shows clamped text + "View more ⌄"; expanded removes clamp + shows full text + "View less ⌃". `:aria-expanded`, smooth.
- Icon badges: reuse existing icon set (grep how other sections render inline SVG/heroicons). Map Vision→eye, Mission→flag, Objectives→check-circle.
- Bilingual "View more"/"View less" lang keys. Verify the data: confirm the cards variant's source provides Vision/Mission/Objectives (CMS `VisionPage` / `$home['vision']` — read the file first).

**DoD:** 3 fixed-height cards, inline expand/collapse works (Alpine), gradient underline, icon badges, bilingual; `php -l`/pint clean. (Behavioral toggle is Alpine — no PHP test needed; just confirm Blade compiles.)

## Req 4 — Mobile download default: white, full-width, portrait 2:3 image  [Agent B]

**Look (`download_app.png`):** clean **white** background, full-width section. Left: "Download our mobile app" heading + gold→blue gradient underline + short body + a 2-column feature checklist (check icon + text). Right: portrait phone screenshot in **2:3** ratio (`aspect-[2/3]`). Keep the existing download CTA button(s) (store/APK links) below the text.

**Build:**
- Rewrite `resources/views/public/home/sections/mobile_app/default.blade.php` (modify the DEFAULT in place — this is the intended default for all tenants).
- Drop `hero-gradient`/dark card; white section, full-bleed width, inner content max-width centered. Image wrapper `aspect-[2/3]` (`object-cover`), shown on all breakpoints (currently hidden on mobile — make it responsive; stack on small screens).
- Preserve existing data keys (`$mobileApp['title'|'body'|'image_url'|'cta_url'|'cta_label']`) and the existing APK link behavior. Feature checklist items can be bilingual lang keys (3 items as in the mock) — keep it data-light.

**DoD:** White full-width section, portrait 2:3 image responsive, CTAs preserved, bilingual; pint/`php -l` clean.

> Agent B owns `vision/cards.blade.php` + `mobile_app/default.blade.php` only.

---

## Req 5 — Superadmin "Display Config" + News/Notices marquee  [Agent C]

**Two parts:**

**(a) Superadmin "Display Config" section** in the theme tab — a clearly-labeled, **extensible** group (future toggles land here). First control: **"Show News & Notices marquee"** (toggle). Persists `theme.marquee.enabled` (bool) into the tenant DB via `$tenant->run()` + flush cache — mirror the exact pattern of an existing theme-tab setter (`selectThemePalette`/`saveThemeSections`). Add a Livewire property + load it in the theme-tab loader + a setter/save method + wire the toggle control in `tenant-detail.blade.php`. Match the theme-tab's existing card/section styling.

**(b) Marquee polish** (`sliding-news-and-notices.png`):
- Label badge text → **"Latest News"** (change the `ticker.label` lang value en/ne from "Latest" to "Latest News"; keep the key).
- **Full-bleed, zero side margin/padding:** the strip already `w-full`; ensure the layout does not wrap it in a padded container and the strip sits flush under the navbar edge-to-edge. The dark badge stays flush-left; remove any horizontal page gutter around the component in `layouts/public.blade.php`.
- **Latest 10 by time:** `TickerService::items()` currently fetches 10 news + 10 notices then merges (up to 20). Change so the final merged+sorted result is **capped to 10** (slice after `sortByDesc('published_at')`). Keep the news+notice merge + url/type mapping.

**DoD:** Toggle appears in superadmin theme tab under a "Display Config" group, saving flips `theme.marquee.enabled` for the tenant (test it); marquee shows ≤10 items by time; badge reads "Latest News" (both locales); full-bleed under navbar. Add a Livewire test: theme tab renders the toggle and saving persists `theme.marquee.enabled`. Add/adjust a `TickerService` test asserting ≤10 items.

> Agent C owns `TenantDetail.php`, `tenant-detail.blade.php`, `TickerService.php`, `news-ticker.blade.php`, `layouts/public.blade.php`, and the ticker lang keys only.

---

## Locked decisions
- Req 3: **one combined `news_grid` card variant** (news + notices + downloads), not separate sections.
- Req 1 & 4: **apply the new defaults to live NCDA** after deploy.
- Req 2: **inline expand** (Alpine), label "View more"/"View less".

## NCDA go-live (orchestrator, post-deploy)
After deploy, set NCDA's `theme.sections.home` selections (welcome→`banner-gold`, vision→`cards`, news_grid→`cards`) and `theme.marquee.enabled=true` — preferably via the superadmin theme tab UI (dogfood). Reproducible tinker fallback (run inside NCDA tenant context):
```php
// php artisan tinker (on prod), within tenant: tenant('ncda')->run(function () {
//   $rows = json_decode(\App\Models\AppSetting::where('key','theme.sections.home')->value('value_json') ?? '[]', true);
//   foreach ($rows as &$r) { if ($r['key']==='welcome') $r['variant']='banner-gold';
//     if ($r['key']==='vision') $r['variant']='cards'; if ($r['key']==='news_grid') $r['variant']='cards'; }
//   \App\Models\AppSetting::updateValue('theme.sections.home', json: $rows);
//   \App\Models\AppSetting::updateValue('theme.marquee.enabled', bool: true);
//   \App\Support\Settings\Settings::flushCache();
// });
```
(Verify exact `updateValue` signature + section-row shape against the running code before executing.)

## Verification
- Orchestrator: consolidated `php -l` + `vendor/bin/pint --test` + targeted `php artisan test` (dedicated test DB) after the parallel barrier.
- Adversarial **review agent** on the full diff (bugs, conventions, regressions, bilingual, full-bleed correctness) before merge.
- **Browser-preview** on `https://ncda.fewaoms.com` after deploy: home shows gold welcome, vision expand, news/notices/downloads cards, white mobile-download with 2:3 image, marquee "Latest News" under navbar; superadmin theme tab shows the Display Config toggle.
