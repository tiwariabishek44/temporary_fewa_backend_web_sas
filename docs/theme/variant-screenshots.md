# Theme variant screenshots

Static preview images for the superadmin Theme picker's **page-section**
variant cards. Each variant is represented by a PNG so the operator sees
the actual look, not just a name.

> **Menu (navbar) variants do NOT use static PNGs.** The Menu tab renders
> each variant as a live, scaled HTML preview via
> `<x-superadmin.menu-variant-preview>` — it reuses the real
> `resources/views/components/public/navigation-{slug}.blade.php` partial
> with the tenant's actual theme (logo, brand colors, org name). See
> `app/Livewire/Superadmin/Tenants/TenantDetail.php::loadMenuPane()` for the
> data shape and `resources/views/components/superadmin/menu-variant-preview.blade.php`
> for the scaling frame. Adding a new menu variant only requires shipping
> the variant blade + registering it in `config/menu_variants.php`; no
> screenshot capture step.

## File layout

```
public/images/theme-previews/
  sections/
    {page}/{section_key}/{variant}.png      # one per home_sections.php variant
```

Examples:
- `public/images/theme-previews/sections/home/banner/default.png`
- `public/images/theme-previews/sections/home/who_we_are/image-left.png`

## Dimensions

| Picker | Target | Notes |
|---|---|---|
| Section variant card | **1440 × 720** PNG | A representative crop of the section as rendered on a 1440-wide viewport. Sections shorter than 720px should be padded with the natural background. |

Cards in the superadmin display at roughly 360 × 180. Source images carry
4× pixel density for HiDPI and to allow the card to grow without rebuilding
the asset.

## Capture workflow

Use Playwright (or any headless Chromium) against a real tenant — `ncda.fewaoms.com`
is the canonical demo for visual captures.

**Section variants** — capture from the public page that renders the section:

```js
await page.setViewportSize({ width: 1440, height: 900 });
// Toggle the variant on a demo tenant first (theme.sections.<page> overlay).
await page.goto('https://ncda.fewaoms.com/');                  // or /about, /contact
const target = await page.locator('[data-section="<key>"]').boundingBox();
await page.screenshot({
  path: 'public/images/theme-previews/sections/<page>/<key>/<variant>.png',
  clip: { x: 0, y: target.y, width: 1440, height: Math.max(720, target.height) },
});
```

(Section blades should ship with a `data-section="<key>"` attribute on their
top-level element so this clip query is stable. Add it on the same PR that
adds the variant.)

## When you add a section variant

Every PR that adds a new section variant must include:

1. The variant blade
   (`resources/views/public/<page>/sections/<key>/<variant>.blade.php`).
2. The variant entry in the manifest (`config/home_sections.php`).
3. The screenshot at the path above, at the target dimensions.
4. A `data-section="<key>"` attribute on the partial's top-level element so
   future re-captures are deterministic.

If the screenshot is omitted, the superadmin picker falls back to a CSS
skeleton with the variant slug as a label. The variant is still selectable;
the picker simply looks worse than it should.

## Why static files (for sections), not live iframes

- Cheaper at render time (no extra HTTP round-trip per card).
- Iframes can't be cropped or scaled cleanly without breaking the variant's
  own layout assumptions.
- A committed PNG is a frozen artifact that survives style regressions in
  the rendered partial — the operator sees the variant *as intended*, not
  whatever the partial happens to render today.
- The cost is one capture per variant added. The convention above keeps
  that capture next to the variant blade so it doesn't drift.

The trade-off is that visual updates to a section variant blade need a fresh
capture. We catch this by greping for the variant slug under
`public/images/theme-previews/sections/` on any PR that touches a section
variant blade.

## Why live HTML (for navbar variants), not static PNGs

Navbar variants are full-width horizontal strips with deeply theme-dependent
output (logo, brand color, org name). A static PNG would freeze the demo
tenant's branding, so picking a variant on a custom-branded tenant would
look wrong in the picker. The live `@include` of the real partial avoids
that drift — the operator always sees the variant **as it will render on
the tenant's actual site**.

The trade-off is that any breakage in a navbar variant blade is now visible
in the picker. That's acceptable: the partial is exercised on the public
site anyway, so a regression there is already a P1.
