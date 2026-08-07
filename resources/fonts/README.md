# Fonts

These TTFs are **server-loaded** by PHP renderers, not all bundled by Vite.
They are read directly from disk by:

- `app/Services/Certificates/Renderer.php::fontDataUri()` — embeds base64
  `@font-face` URIs into the certificate HTML that wkhtmltopdf rasterises to PDF.
- `app/Services/IdCards/Renderer.php::fontStyleBlock()` — emits a
  `<style>@font-face{...}</style>` block consumed by the ID-card SVG/PDF
  template.

Vite (`resources/css/app.css`) additionally bundles 2 of them into
`public/build/assets/` for the admin/public UI that needs Devanagari glyphs
in the browser. The rest are server-only — Vite never sees them.

## Validity rule

All files MUST be real TrueType / OpenType binaries. A `Renderer`
magic-byte guard (added in T5-002) throws `RuntimeException` if the
first 4 bytes aren't `00 01 00 00`, `OTTO`, `true`, or `typ1`. CI script
`scripts/check-fonts.sh` enforces the same invariant on every push,
catching the "saved HTML-page as font" regression that historically caused
wkhtmltopdf to silently substitute sans-serif (no Devanagari glyphs).

Before adding or replacing a font, run:

```bash
file resources/fonts/YourFont.ttf
# Expected: "TrueType Font data, ..."
```

## Inventory

| File | Used by | Notes |
|---|---|---|
| NotoSansDevanagari-Regular.ttf | Certificate + ID-card + Vite UI | Devanagari body text |
| NotoSansDevanagari-Bold.ttf    | ID-card + Vite UI                | Devanagari bold (heading, name) |
| NotoSansDevanagari-SemiBold.ttf| Certificate                      | Devanagari semi-bold (title) |
| NotoSans-Regular.ttf           | Certificate + ID-card            | Latin body text |
| NotoSans-SemiBold.ttf          | Certificate + ID-card            | Latin semi-bold (labels, headings) |
| Marcellus-Regular.ttf          | ID-card (institutional-portrait) | Latin display serif (org + member names); Devanagari names use Noto Sans Devanagari |
| ~~NotoSerif-Bold.ttf~~          | _deleted T5-006_                 | was unused (~750 KB) |
| ~~NotoSerif-Regular.ttf~~       | _deleted T5-006_                 | was unused (~720 KB) |
| ~~NotoSerifDevanagari-Bold.ttf~~| _deleted T5-006_                 | was unused (~250 KB) |
| ~~NotoSerifDevanagari-Regular.ttf~~| _deleted T5-006_              | was unused (~245 KB) |

## Adding a new font

1. Drop the `.ttf` into this directory.
2. Run `bash scripts/check-fonts.sh` — must pass.
3. If the renderer needs it, add an entry to
   `Renderer::fontSources()` (certificates) or
   `Renderer::fontStyleBlock()` (ID cards).
4. If the browser UI needs it, add a `@font-face` block in
   `resources/css/app.css` so Vite picks it up.
5. Commit the font binary alongside the wiring change.
