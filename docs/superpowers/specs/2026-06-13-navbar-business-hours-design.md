# Navbar business hours + CTA-button control (per-tenant)

**Date:** 2026-06-13
**Branch:** `feature/navbar-business-hours` (worktree off `origin/main` @ de5de5d)
**Scope:** One PR. Web only (`fewaoms_web_saas`). No mobile, no API.

## Problem

The public navbar shows two right-side CTA buttons — **Become Member** (`route('register.show')`)
and **Login** (`route('login')`) — hard-coded in three shared variant partials. Some tenants
(e.g. SKKS, a cooperative info site) don't want those CTAs and would rather surface their
**business hours** (opening/closing time + working days) in that slot.

Decision (approved): **two independent per-tenant toggles** — one to hide the CTA buttons, one to
show business hours — so each tenant opts in independently and tenants that don't (NCDA etc.) are
untouched.

## Behavior

Two new controls in the **Theme tab → Display Config** card (per-tenant, beside the existing
"Show News & Notices marquee" toggle):

| Control | Type | Save |
|---|---|---|
| **Hide "Login" & "Become Member" buttons** | toggle | instant (like marquee) |
| **Show business hours in navbar** | toggle | instant |
| → Opening time | `<input type="time">` | via **Save hours** button |
| → Closing time | `<input type="time">` | via **Save hours** button |
| → Working days | 7 checkboxes Sun–Sat | via **Save hours** button |

The opening/closing/days fields render only when the business-hours toggle is ON.

### Navbar right-side slot logic (one resolution, all 3 variants)

Precedence:
1. **business hours enabled AND has usable data** → render hours:
   `🕐 9:00 AM – 5:00 PM` in the *Become Member* position, `📅 Sun – Fri` in the *Login* position.
2. else **CTA not hidden** → render *Become Member* + *Login* (today's behavior).
3. else → render nothing in that slot.

Hours win over buttons when both are on. A tenant may also hide the buttons without adding hours
(slot goes empty). The language toggle (EN/नेपाली) is unaffected — keep it exactly as-is in all
states.

## Storage — per-tenant `theme_settings` rows

Same mechanism as `theme.marquee.enabled` (write via `ThemeSetting::updateOrCreate()` + `Theme::clear()`;
read via cached `Theme::get()`).

| Key | Column | Example |
|---|---|---|
| `theme.cta_buttons.hidden` | `value_bool` | `true` |
| `theme.business_hours.enabled` | `value_bool` | `true` |
| `theme.business_hours.open` | `value_string` | `"09:00"` |
| `theme.business_hours.close` | `value_string` | `"17:00"` |
| `theme.business_hours.days` | `value_string` (CSV) | `"sun,mon,tue,wed,thu,fri"` |

> **Critical:** `App\Support\Theme\Theme::all()` selects only `value_string` + `value_bool`
> (`value_string ?? value_bool`). It does **not** read `value_json`/`value_int`. So working-days
> MUST be a comma-CSV stored in `value_string` — not JSON — or `Theme::get()` returns null.
> When writing a bool, set `value_string = null` and `value_bool = $next` (mirror the marquee writer
> exactly). When writing strings (open/close/days) set `value_bool = null`.

## Components / files

**New** — `app/View/Components/Public/NavbarActions.php` + view
`resources/views/components/public/navbar-actions.blade.php`:
- Constructor arg `string $variant` (`classic|centered|compact`).
- Resolves mode from `Theme::get()`:
  - `$hideCta = (bool) Theme::get('theme.cta_buttons.hidden', false)`
  - `$hoursOn = (bool) Theme::get('theme.business_hours.enabled', false)`
  - `$open/$close = Theme::get('theme.business_hours.open'|'.close')`
  - `$days = array_filter(explode(',', (string) Theme::get('theme.business_hours.days', '')))`
  - `mode = ($hoursOn && ($open || $close || $days)) ? 'hours' : (!$hideCta ? 'cta' : 'none')`
- View `@switch($variant)` to render the CTA markup matching each variant's existing button styling
  (Classic: pill buttons; Centered: small icon links inside the colored top segment; Compact: small
  pills), and a variant-adapted **hours** block. Reads tenant context so it works in the live navbar
  AND the superadmin Menu-tab preview (both run in tenant context — preview embeds the same partials).

**Edit** the three variant partials — replace the existing Become Member + Login button block with
`<x-public.navbar-actions variant="classic" />` (resp. centered/compact). Keep mobile-sidebar CTA
handling consistent (apply the same precedence inside the mobile drawer block).
- `resources/views/components/public/navigation-classic.blade.php` (buttons ~L119-120, mobile ~L149-191)
- `resources/views/components/public/navigation-centered.blade.php` (buttons ~L70/76)
- `resources/views/components/public/navigation-compact.blade.php` (buttons ~L67-68)

**Edit** superadmin Livewire `app/Livewire/Superadmin/Tenants/TenantDetail.php`:
- Props: `bool $ctaButtonsHidden`, `bool $businessHoursEnabled`, `string $businessHoursOpen`,
  `string $businessHoursClose`, `array $businessHoursDays`.
- Load all five in `loadThemeTab()` (beside `marqueeEnabled`), reading from tenant `Theme::get()`.
- `toggleCtaHidden()` and `toggleBusinessHoursEnabled()` — instant-save, mirror `toggleMarqueeEnabled()`
  (run in `$this->tenant->run()`, `updateOrCreate` + `Theme::clear()`, flash, try/catch).
- `saveBusinessHours()` — validate (`open`/`close` = `H:i`; `days` subset of sun..sat); persist the
  three string rows; `Theme::clear()`; flash.

**Edit** superadmin blade `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php`
Display Config card (~L532-555): add the two toggle rows + the conditional time/day/Save block.
Use the tenant-admin design tokens already used in that card (text-text/border-border/bg-brand-* ,
sharp edges, no `dark:`).

**i18n** — `lang/en/nav.php` + `lang/ne/nav.php`: day short names (`sun`..`sat`) and an "Open" label
under a `nav.public.hours.*` namespace. Time rendered numerically with AM/PM. Working days condense
to ranges when contiguous (`Sun – Fri`); non-contiguous → comma list (`Sun, Tue, Thu`). Put the
day-range formatter in a small testable helper (e.g. a static method on `NavbarActions` or a
`Support` helper) so it can be unit-tested without a browser.

## Tests

- Feature tests (superadmin, tenant context): `toggleCtaHidden`, `toggleBusinessHoursEnabled`,
  `saveBusinessHours` each persist the correct `theme_settings` key/column and clear cache.
- Unit test for the day-range formatter: `[sun,mon,tue,wed,thu,fri] → "Sun – Fri"`,
  `[sun,tue,thu] → "Sun, Tue, Thu"`, `[sat] → "Sat"`, `[] → ""`, wrap case `[fri,sat,sun]` documented.
- Follow repo conventions (`php vendor/bin/phpunit --filter=...`). Tenant-API-style tests that hit
  HTTP routes 404 locally without tenant context — prefer Livewire/service-level assertions.

## Out of scope / non-goals

- No change to the language toggle, contact bar, logo, or menu links.
- No new DB migration (reuses `theme_settings`).
- No mobile app, no `/api/v1/*` change (so no ApiEndpointDescriptionsSeeder touch).
- No global/all-tenant button removal — strictly per-tenant via the toggles.

## Verification before merge

- Test suite green in the worktree.
- Adversarial diff review (green tests are not the gate).
- Real-browser check on a tenant: toggle each switch in superadmin, confirm the live public navbar
  (and the Menu-tab preview) reflects all three slot states across the selected variant.
- Stop at the merge/deploy gate and confirm with the user before PR → production.
