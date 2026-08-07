{{-- Live HTML preview of a public navbar variant, scaled to fill its card.
     - Inner wrapper is rendered at the real public-site width (1440px) and
       transform-scaled down via the `--mv-scale` CSS variable. The card has
       no fixed aspect ratio: its height is set imperatively to the navbar's
       *actual* scaled height, so the card hugs the navbar exactly — no empty
       band below short single-row variants (compact), no clipping of taller
       two-row variants (classic / centered). `transform-origin: top left`
       anchors the navbar to the card's corner regardless of scale.
     - The card carries the tenant's palette inline as CSS variables so
       Tailwind utilities like `text-brand-primary` / `border-border` / `bg-surface`
       inside the navbar resolve against the tenant's actual theme (the
       superadmin chrome doesn't inject these, so without this scope the navbar
       would render with default fallback colors and look "wrong" vs. live).
     - `pointer-events: none` neutralizes clicks, dropdowns, and forms inside
       the preview so the operator can't navigate away or trigger sticky JS.
     - The scoped <style> block (emitted @once) downgrades `position: sticky/fixed`
       and high z-index escape hatches so the preview cannot leak above the picker.
     - Fitting is driven by an Alpine `x-data` component on the card rather than
       a page-level inline <script>: this is the picker's robust answer to the
       hidden-tab problem. The Menu tab is rendered server-side by Livewire
       (`@if ($activeTab === 'menu')`), so the cards are *absent* from the DOM
       until the operator switches to the tab, at which point Livewire morphs
       them in. Inline <script> tags arriving via a Livewire morph do NOT
       execute, but Alpine re-initializes morphed-in `x-data` automatically —
       so the measure routine always runs when the card first appears. We
       re-fit on init (deferred across frames to clear the 0-width first
       frame), on window resize, and via a ResizeObserver for later width
       changes. --}}

@php
    $paletteColors = $payload['paletteColors'] ?? [];
    $cssVars = '';

    // (1) Emit the raw palette vars (--color-primary, --color-text_muted, …).
    // These match the keys the public layout sets on :root.
    foreach ($paletteColors as $key => $value) {
        $cssVars .= '--color-'.$key.':'.$value.';';
    }

    // (2) Emit the Tailwind *token* vars (--color-brand-primary, --color-text-muted,
    // …) directly on this card too. Why both?
    //
    // The navbar partials use utilities like `text-brand-primary`, `bg-surface`,
    // `border-border`, `text-text-muted` — these resolve `var(--color-brand-primary)`
    // etc. In Tailwind v4 the `@theme` block in resources/css/app.css *anchors*
    // those `--color-brand-*` / token vars at `:root` (e.g.
    //   --color-brand-primary: var(--color-primary, #3B82F6);
    //   --color-text-muted:    var(--color-text_muted, #475569);
    //   --color-border:        var(--color-border, #E2E8F0);
    // ). On the public site the layout also sets `--color-primary` on `:root`,
    // so the indirection resolves to the tenant palette. In the superadmin
    // chrome nothing sets `--color-primary` on :root, so the :root-anchored
    // token vars fall through to their hard-coded blue/gray defaults — the
    // card-scoped `--color-primary` from step (1) never reaches them.
    //
    // Redefining the token vars on the card (a descendant of :root) overrides
    // the :root @theme value for everything inside the card, so the navbar
    // renders in the tenant's real palette. Defaults below mirror app.css's
    // `@theme` fallbacks exactly, so a missing palette key degrades identically.
    // Note the underscore→hyphen rename: palette `text_muted` → token `text-muted`.
    $p = fn (string $key, string $default) => $paletteColors[$key] ?? $default;
    $primary = $p('primary', '#3B82F6');

    $cssVars .= '--color-brand-primary:'.$primary.';';
    // Derived hover shade — matches app.css: color-mix(in srgb, <primary> 80%, black).
    $cssVars .= '--color-brand-primary-600:color-mix(in srgb, '.$primary.' 80%, black);';
    $cssVars .= '--color-brand-secondary:'.$p('secondary', '#10B981').';';
    $cssVars .= '--color-brand-accent:'.$p('accent', '#F59E0B').';';
    $cssVars .= '--color-surface:'.$p('surface', '#F8FAFC').';';
    $cssVars .= '--color-surface-alt:'.$p('background', '#FFFFFF').';';
    $cssVars .= '--color-border:'.$p('border', '#E2E8F0').';';
    $cssVars .= '--color-text:'.$p('text', '#1F2937').';';
    $cssVars .= '--color-text-muted:'.$p('text_muted', '#475569').';';

    // (3) Logo aspect ratio. The superadmin chrome's :root has no
    // --logo-aspect-ratio, so without this the navbar partial's
    // var(--logo-aspect-ratio, 2 / 1) fallback always shows 2:1 in the preview.
    // Scoping it on the card makes the preview reflect the tenant's real ratio.
    $cssVars .= '--logo-aspect-ratio:'.($payload['logoRatioCss'] ?? '2 / 1').';';
@endphp

<div
    x-data="{
        fit() {
            const w = this.$el.clientWidth;
            if (w <= 0) { return false; } // not visible yet — caller retries
            const scale = w / 1440;
            this.$el.style.setProperty('--mv-scale', scale.toString());
            // Card height follows the navbar's real height at this scale so the
            // card hugs the navbar (no empty band, no clipping) across variants.
            const inner = this.$refs.nav;
            if (inner) {
                // scrollHeight ignores the CSS transform, so it reports the
                // un-scaled natural navbar height as laid out at 1440px.
                this.$el.style.height = (inner.scrollHeight * scale) + 'px';
            }
            return true;
        },
        refit() {
            // The card can be 0px on the frame Alpine initializes it (tab just
            // morphed in). Retry across a few animation frames until it has a
            // real width, then stop. Store the pending rAF id so teardown can
            // cancel it — otherwise the loop keeps calling fit() on a detached
            // $el for up to 20 frames after the tab is morphed out.
            if (this._rafId) { cancelAnimationFrame(this._rafId); }
            let tries = 0;
            const attempt = () => {
                if (this.fit() || ++tries >= 20) { this._rafId = null; return; }
                this._rafId = requestAnimationFrame(attempt);
            };
            this._rafId = requestAnimationFrame(attempt);
        },
        init() {
            this.refit();
            this._onResize = () => this.fit();
            window.addEventListener('resize', this._onResize);
            if (typeof ResizeObserver !== 'undefined') {
                this._ro = new ResizeObserver(() => this.fit());
                this._ro.observe(this.$el);
            }
        },
        destroy() {
            if (this._rafId) { cancelAnimationFrame(this._rafId); this._rafId = null; }
            window.removeEventListener('resize', this._onResize);
            if (this._ro) { this._ro.disconnect(); }
        },
    }"
    class="relative w-full overflow-hidden rounded-md border border-gray-200 bg-white"
    style="height: 0; {{ $cssVars }}"
    data-menu-variant-preview-card>
    <div class="pointer-events-none absolute left-0 top-0 origin-top-left"
         style="width: 1440px; transform: scale(var(--mv-scale, 0.25));"
         x-ref="nav">
        <div data-menu-variant-preview>
            @include('components.public.navigation-'.$slug, $payload)
        </div>
    </div>
</div>

@once
    <style>
        /* Scope these overrides to the preview wrapper only — never affects the
           real public site. Neutralizes sticky/fixed positioning and the
           extreme z-index values used by the live navbar for mega menus. */
        [data-menu-variant-preview] header,
        [data-menu-variant-preview] [class*="sticky"],
        [data-menu-variant-preview] [class*="fixed"] {
            position: static !important;
            top: auto !important;
            inset: auto !important;
        }
        [data-menu-variant-preview] [class*="z-["] {
            z-index: auto !important;
        }
        /* The mobile sidebar drawer is rendered absolutely off-canvas in the
           real navbar. Hide it in the preview so it doesn't leak below the
           navbar row at scaled sizes. */
        [data-menu-variant-preview] [data-nav-sidebar],
        [data-menu-variant-preview] [data-nav-sidebar-overlay] {
            display: none !important;
        }
        /* Anchors / buttons must not respond to clicks in the preview. */
        [data-menu-variant-preview] a,
        [data-menu-variant-preview] button,
        [data-menu-variant-preview] form {
            pointer-events: none !important;
        }
    </style>
@endonce
