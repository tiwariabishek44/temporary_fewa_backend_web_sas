<?php

return [

    'renderer' => [
        'driver' => env('ID_CARD_RENDERER_DRIVER', env('APP_ENV') === 'testing' ? 'fake' : 'imagick'),
        'imagick' => [
            'device_scale_factor' => (int) env('ID_CARD_RENDER_SCALE', 2),
        ],
    ],

    /*
     |--------------------------------------------------------------------------
     | Layout presets
     |--------------------------------------------------------------------------
     |
     | The platform now ships a SINGLE selectable ID-card design:
     | `vertical-standard` (the approved portrait card — see
     | updates/idcard-preview/SPEC.md). Only presets with `selectable => true`
     | are offered in the tenant-admin designer picker.
     |
     | The legacy presets below are kept (selectable => false) so already-issued
     | cards keep rendering and IdCardTemplate::booted() can still coerce their
     | layout_keys — DO NOT delete them.
     */
    'presets' => [
        'vertical-standard' => [
            'name' => 'Vertical Standard',
            'layout' => 'vertical-standard',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'thumbnail' => 'idcards/thumbs/vertical-standard.png',
            'colors' => ['primary' => '#12284C', 'secondary' => '#C9A24B', 'accent' => '#C9A24B'],
            'selectable' => true,

            /*
             | Shrink-to-fit boxes for the header text. `org.name_en` is free text,
             | so a long org name used to run straight off the 638-unit card and get
             | clipped by the rounded clip-path. App\Services\IdCards\TextFitter
             | measures the real font metrics and emits {{org_name_size}} &c, which
             | the layout consumes as its font-size. A name that already fits keeps
             | the design's `base` size, so short-named tenants render unchanged.
             |
             | max_width 534 = the card's own 52-unit body gutter on both sides
             | (638 - 2*52), so the title lines up with the detail rows below it.
             | `_back` specs exist because back.svg draws the same string smaller.
             | `uppercase` is measured because the BROWSER previews apply
             | text-transform (librsvg ignores it) and the size must fit both.
             |
             | There is deliberately NO minimum size here — see TextFitter::HARD_FLOOR.
             | A floor that can BIND is a floor that can clip, which is the bug being
             | fixed: an earlier draft of this config floored the title at 12 and a
             | 105-character name promptly rendered 787 units wide on a 638-unit card.
             */
            'text_fit' => [
                'org_name' => [
                    'base' => 30, 'max_width' => 534,
                    'letter_spacing' => 1.5, 'uppercase' => true,
                    'font' => 'NotoSans-SemiBold.ttf',
                ],
                'org_tagline' => [
                    'base' => 16, 'max_width' => 534,
                    'letter_spacing' => 4,
                    'font' => 'NotoSans-SemiBold.ttf',
                ],
                'org_name_back' => [
                    'source' => 'org_name',
                    'base' => 25, 'max_width' => 534,
                    'letter_spacing' => 1.5, 'uppercase' => true,
                    'font' => 'NotoSans-SemiBold.ttf',
                ],
                'org_tagline_back' => [
                    'source' => 'org_tagline',
                    'base' => 15, 'max_width' => 534,
                    'letter_spacing' => 3,
                    'font' => 'NotoSans-SemiBold.ttf',
                ],
            ],
        ],
        'institutional-portrait' => [
            'name' => 'Institutional Portrait',
            'layout' => 'institutional-portrait',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'thumbnail' => 'idcards/thumbs/institutional-portrait.png',
            'colors' => ['primary' => '#12284C', 'secondary' => '#FBFAF6', 'accent' => '#C9A24B'],
            'selectable' => false,
        ],
        // Pixel-exact fork of `institutional-portrait` (same portrait CR80 canvas,
        // same 2-signature attestation block) rebuilt to the approved Rolpali
        // FINAL mockup: curved blue header, pointed gold band, guilloché security
        // background, dual address, position/citizenship/join-date slots and a
        // verification-QR back. Colors come from template tokens so ANY tenant can
        // restyle it; the per-tenant field-slot map (options_json.fields) drives
        // which member/custom fields fill the new tokens. Cross-tenant selectable.
        'institutional-portrait-v2' => [
            'name' => 'Institutional Portrait v2',
            'layout' => 'institutional-portrait-v2',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'thumbnail' => 'idcards/thumbs/institutional-portrait-v2.png',
            'colors' => ['primary' => '#12284C', 'secondary' => '#C9A24B', 'accent' => '#B01E28'],
            'selectable' => true,
            // Opt IN to long-Nepali BS dates ("२०८३ असार १७ गते") for {{issue_bs}}/
            // {{valid_bs}}. Presets WITHOUT this flag keep the original ISO BS
            // ("2083-03-17") so shipped layouts (institutional-portrait, …) are
            // byte-identical. Only this v2 layout requests the long form.
            'bs_date_style' => 'long_ne',

            /*
             | Shrink-to-fit boxes for the bilingual header (see TextFitter).
             |
             | This header is NOT centred on the card: the emblem sits at the left
             | (x 31..129) and the identity block is centred at x=376 on the FRONT but
             | x=378 on the BACK. The usable box is bounded by the emblem on one side
             | and the card edge on the other, so the two sides need different widths:
             | 464 about x=376 gives x 144..608, and 460 about x=378 gives x 148..608 —
             | both ~15 units clear of the emblem with a ~30-unit right gutter. (Reusing
             | 464 on the back would push the text to 610, past that gutter.)
             |
             | The Devanagari name is the one that actually overflows for real tenants:
             | NCDA's is 36 characters and renders at 28.9 instead of 30.
             */
            'text_fit' => [
                'org_name_ne' => [
                    'base' => 30, 'max_width' => 464,
                    'font' => 'NotoSansDevanagari-Bold.ttf',
                ],
                'org_name' => [
                    'base' => 18, 'max_width' => 464,
                    'letter_spacing' => 0.4,
                    'font' => 'NotoSans-SemiBold.ttf',
                ],
                'org_name_ne_back' => [
                    'source' => 'org_name_ne',
                    'base' => 28, 'max_width' => 460,
                    'font' => 'NotoSansDevanagari-Bold.ttf',
                ],
                'org_name_back' => [
                    'source' => 'org_name',
                    'base' => 17, 'max_width' => 460,
                    'letter_spacing' => 0.4,
                    'font' => 'NotoSans-SemiBold.ttf',
                ],
            ],
        ],
        // Bespoke reproduction of the PHYSICAL NCDA परिचय पत्र (Nepal Chemists &
        // Druggists Association, Kathmandu District Branch), built on the SAME
        // institutional-portrait-v2 engine (field-slot map, text-fit header, QR back,
        // long-BS expiry) but restyled to the printed card: a wavy red->navy header,
        // caduceus medallion, red-outlined "परिचय पत्र" title box, cyan body, a firm
        // row and six configurable member-info rows on the front; INSTRUCTIONS + square
        // QR + समाप्ती मिति ({{valid_bs}}) + an "if found, return to" block on the back.
        // Colours come from template tokens so any tenant CAN restyle it; the per-tenant
        // field-slot map (options_json.fields) drives which member/custom fields fill the
        // six rows. Cross-tenant selectable — assign it to NCDA post-deploy (mints the
        // IdCardTemplate), same runtime step as institutional-portrait-v2 / Rolpali.
        'ncda-portrait' => [
            'name' => 'NCDA Portrait',
            'layout' => 'ncda-portrait',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'thumbnail' => 'idcards/thumbs/ncda-portrait.png',
            // Measured off the physical NCDA card scans (temp-assets/ncda-idcard-mocks):
            // navy #023B82 (org EN name, branch/address, member rows), red #EE1B22
            // (org NE name, firm name, title box, edge bars) and the rendered body cyan
            // #9BDBF7 (the front/back SVGs paint {{secondary}} with NO white overlay, so
            // the token IS the rendered body colour — see the dropped white rect).
            'colors' => ['primary' => '#023B82', 'secondary' => '#9BDBF7', 'accent' => '#EE1B22'],
            'selectable' => true,
            // Opt IN to the compact Devanagari slash BS date ("२०८४/०१/०१") for
            // {{valid_bs}} (समाप्ती मिति) on the back — the exact form printed on the
            // physical card. Scoped to this preset only (slash_ne); every other layout
            // keeps its own style (long_ne / ISO BS) byte-for-byte. The front carries
            // NO dates.
            'bs_date_style' => 'slash_ne',

            /*
             | Shrink-to-fit boxes for the bilingual header (see TextFitter). The NCDA
             | header is NOT centred on the card: the org-name block is centred on
             | x=350 while the caduceus emblem occupies x=50..104 on the front
             | (front.svg, the <image> next to the header) and x=50..102 on the back
             | (back.svg). NCDA's Devanagari name ("नेपाल औषधी व्यवसायी संघ", 21 chars)
             | fits at the base; the long English name ("Nepal Chemists & Druggists
             | Association") is the one that actually shrinks.
             |
             | max_width IS THE EMBLEM CLEARANCE, NOT THE CARD WIDTH.
             | ──────────────────────────────────────────────────────
             | A block centred on x=350 reaches x = 350 - width/2 on its left, so it
             | touches the front emblem's right edge (104) the moment its rendered
             | width passes 2*(350-104) = 492 px. The boxes used to be 560 / 540 —
             | ABOVE that threshold — which meant shrink-to-fit could not save this
             | collision: a tenant whose Devanagari org name is long enough simply
             | capped at 560 and landed 34 px INSIDE the emblem, and NCDA's own
             | English line cleared it by only 10 px. This preset is selectable by
             | any tenant, so that is a live hazard, not an NCDA-specific one.
             |
             | 484 puts the left edge at x=108: 4 px clear of the front emblem and
             | 6 px clear of the back's (which is 2 px narrower). It costs NCDA
             | nothing — its own strings measure 471 px (English, incl. 0.3
             | letter-spacing over 38 chars) and 455 px (Devanagari) against these
             | very faces, so neither shrinks and the card renders exactly as
             | calibrated. Devanagari is additionally measured by GD WITHOUT shaping,
             | i.e. ~13-17% wider than librsvg actually draws it (see TextFitter), so
             | the cap errs further toward safety for conjunct-heavy names.
             |
             | Enforced pixel-side by tools/idcard-preview/collisions.mjs, where both
             | emblems are RESERVED zones.
             */
            // Serif measurement faces — the physical card is set in a traditional
            // serif type, so the SVG uses Noto Serif (Latin) / Noto Serif Devanagari
            // (Nepali) and TextFitter must measure against the SAME faces. Both are
            // baked into the image (resources/fonts/*.ttf -> Dockerfile fontconfig).
            // Base sizes are NOT design guesses: each was solved against the physical
            // card scan by measuring the rendered INK width of that exact string at two
            // probe sizes and inverting the linear width(size) relation onto the scan's
            // own ink width for the line (org EN 39.5 mm on a 53.98 mm card). The
            // pre-2026-07-23 bases (16/28/14/22) rendered roughly 60% of the printed
            // width — the card read far too small. The back's org lockup is the SAME
            // size as the front's on the physical card, so front and back now share
            // their bases; the two specs stay separate only so a future design can
            // diverge again.
            // org_name_ne is the ONE spec no longer solved that way — see below.
            /*
             | org_name_ne is bounded by the HEADER'S VERTICAL BUDGET, not by the
             | card's width.
             |
             | Its 46 came from matching the scan's ink WIDTH (39.8 mm / 467 px).
             | That works only for a condensed face. Noto Serif Devanagari sets this
             | string's ि/ी/ौ matras ~14 px above its headline at 46, making the line
             | 44 px tall where the card's own face is 32 — tall enough to run
             | straight through the navy rule the card draws between the two org
             | names, on BOTH faces. Rules are obstacles, and the collision gate now
             | treats them as such.
             |
             | The fix is vertical room, not a smaller line. On the FRONT everything
             | between the motto's ink (ends y=88, not moved) and the chip bar
             | (starts y=228) is a fixed 139 px budget; the English name (24 px), the
             | 4 px rule, this line, the branch line (26 px) and the address line
             | (22 px) must all fit with their gaps. That gives, empirically:
             |
             |     size  ink w   ink h   motto gap + chip-bar gap left over
             |      42    420     38            11    (5 and 6, or 4 and 7)
             |      43    430     41             8
             |      44    440     42             7
             |      45    450     42             7    <- same height as 44, 10 px wider
             |      46    460     44             5    (3 and 2 — crowds both)
             |      47    470     45             4    (2 and 2 — crowds both)
             |
             | 45 is the ceiling: it is the largest size whose ink still leaves >= 3 px
             | at BOTH ends of the budget (the matra's top edge quantises, so 45 costs
             | nothing over 44 — measured, not extrapolated). The card's own 467 px is
             | out of reach at 5 px of rule clearance; 450 px is 96% of it.
             |
             | Front and back MUST stay equal — the card prints the two lockups alike.
             | The BACK could take more (it has spare room above the lockup, which is
             | why its English name and rule move up 16 / 14.5 px), so it takes the
             | front's ceiling.
             */
            'text_fit' => [
                'org_name_ne' => [
                    'base' => 45, 'max_width' => 484,
                    'font' => 'NotoSerifDevanagari-Bold.ttf',
                ],
                'org_name' => [
                    'base' => 22.9, 'max_width' => 484,
                    'letter_spacing' => 0.3,
                    'font' => 'NotoSerif-Bold.ttf',
                ],
                'org_name_ne_back' => [
                    'source' => 'org_name_ne',
                    'base' => 45, 'max_width' => 484,
                    'font' => 'NotoSerifDevanagari-Bold.ttf',
                ],
                'org_name_back' => [
                    'source' => 'org_name',
                    'base' => 22.9, 'max_width' => 484,
                    'letter_spacing' => 0.3,
                    'font' => 'NotoSerif-Bold.ttf',
                ],
            ],
        ],
        'horizontal-photo-left' => [
            'name' => 'Horizontal Photo-Left',
            'layout' => 'horizontal-photo-left',
            'has_back' => true,
            'thumbnail' => 'idcards/thumbs/horizontal-photo-left.png',
            'colors' => ['primary' => '#1E3A5F', 'secondary' => '#FFFFFF', 'accent' => '#4A90D9'],
            'selectable' => false,
        ],
        'vertical-badge' => [
            'name' => 'Vertical Badge',
            'layout' => 'vertical-badge',
            'has_back' => true,
            'thumbnail' => 'idcards/thumbs/vertical-badge.png',
            'colors' => ['primary' => '#2C1810', 'secondary' => '#FFFFF0', 'accent' => '#C49B2A'],
            'selectable' => false,
        ],
        'premium-gradient' => [
            'name' => 'Premium Gradient',
            'layout' => 'premium-gradient',
            'has_back' => true,
            'thumbnail' => 'idcards/thumbs/premium-gradient.png',
            'colors' => ['primary' => '#0D4F4F', 'secondary' => '#FFFFFF', 'accent' => '#2EC4B6'],
            'selectable' => false,
        ],
        'minimalist' => [
            'name' => 'Minimalist',
            'layout' => 'minimalist',
            'has_back' => true,
            'thumbnail' => 'idcards/thumbs/minimalist.png',
            'colors' => ['primary' => '#333333', 'secondary' => '#FFFFFF', 'accent' => '#666666'],
            'selectable' => false,
        ],
        'modern-dark' => [
            'name' => 'Modern Dark',
            'layout' => 'modern-dark',
            'has_back' => false,
            'thumbnail' => 'idcards/thumbs/modern-dark.png',
            'colors' => ['primary' => '#1A1A2E', 'secondary' => '#E0E0E0', 'accent' => '#E94560'],
            'selectable' => false,
        ],
        'photo-top-stack' => [
            'name' => 'Photo-Top Stack',
            'layout' => 'photo-top-stack',
            'has_back' => true,
            'thumbnail' => 'idcards/thumbs/photo-top-stack.png',
            'colors' => ['primary' => '#1B4332', 'secondary' => '#FFFFFF', 'accent' => '#40916C'],
            'selectable' => false,
        ],
    ],

];
