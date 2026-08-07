<!-- docs/30-modules/id-cards.md -->
# ID Cards

## Overview

The ID Card module allows admins to design templates, issue cards to members and other roles, and asynchronously render them as PNG images. Each template defines a layout (SVG), colors, dimensions, and optional back side. Members can have their photo, name, member code, and validity embedded. Renders are cached by template version and payload hash to avoid redundant re-generation.

ID cards fit into the SaaS as a value-add for membership organizations: cooperatives and clubs issue physical or digital cards for verification. The system supports bulk generation (multiple members at once) and individual re-renders.

## Architecture

The render pipeline is:

1. Admin selects or creates a template with layout, colors, and optional back side → stored in `id_card_templates` table
2. Admin navigates to ID Card Generator (`/admin/id-cards/generator`), selects template, and member(s) → creates `IdCardIssue` rows with `render_status='pending'`
3. Livewire component (`app/Livewire/Admin/IdCards/IdCardGenerator.php`) dispatches `RenderIdCardJob` to the `renders` queue
4. Queue worker picks up the job and invokes `app/Services/IdCards/Renderer::render()`
5. Renderer loads layout SVE from `resources/idcards/layouts/{layout_key}/{front,back}.svg`, substitutes placeholders (name, member_code, photo, qr, colors, etc.), and passes to the driver
6. `ImagickIdCardDriver` (configured by `ID_CARD_RENDERER_DRIVER=imagick`) rasterizes SVG → PNG at device scale factor (`ID_CARD_RENDER_SCALE`, default 2)
7. Job calls `IssueService::finalize()` to store front/back PNGs as `File` records, linked to the issue
8. Job writes `cache_hash` (SHA256 of template ID + updated_at + payload) to signal readiness
9. Livewire component polls `IdCardIssue::render_status` every 1-2s (via `#[Computed]` or wire:poll) and shows preview once `render_status='ready'`
10. Admin can download as PNG or manage failed renders (retry/delete)

### Template lifecycle

- **Create**: Admin design form specifies layout key (preset), colors, dimensions, has_back flag, optional logo
- **Update**: Template `updated_at` increments; in-flight issues ignore the change; new/re-queued issues use fresh render
- **Delete**: Cascades to issues (configurable: soft-delete or hard-delete with file cleanup)

### Livewire polling

The `IdCardGenerator` component tracks:
- `pendingIssueId` (single issue mid-generation)
- `pendingBulkIds` (array of issues in bulk generation)
- `isGenerating` flag (UI spinner)
- `previewDataUri` (refreshed when ready)

Component re-queries `IdCardIssue` rows every render cycle to check `render_status`.

## How to add a new layout

### Directory structure

All layouts live under `resources/idcards/layouts/{layout_key}/`:

```
resources/idcards/layouts/
├── horizontal-photo-left/
│   ├── front.svg
│   └── back.svg
├── vertical-badge/
│   ├── front.svg
│   └── back.svg
└── your-new-layout/
    ├── front.svg
    └── back.svg (optional if has_back=false)
```

### Steps

1. **Design SVG**: Use Inkscape, Figma, or a design tool to create front.svg. Include placeholder markers for dynamic content:
   - `{{primary}}` — primary color (e.g., `#1E3A5F`)
   - `{{secondary}}` — secondary color
   - `{{accent}}` — accent color
   - `{{name}}` — member name (sanitized via htmlspecialchars ENT_XML1)
   - `{{member_code}}` — member ID code
   - `{{phone}}` — phone number
   - `{{address}}` — address
   - `{{validity}}` — validity date or "Lifetime"
   - `{{photo}}` — photo as data URI (JPEG/PNG)
   - `{{logo}}` — organization logo as data URI
   - `{{qr}}` — QR code as data URI
   - `{{verification_url}}` — plaintext verification URL

2. **SVG best practices**:
   - Use `<image href="{{photo}}" />` for embedded images (Imagick will decode)
   - Use text elements for `{{name}}`, `{{member_code}}`, etc.
   - Set `fill="{{primary}}"` or `style="fill:{{primary}}"` for color placeholders
   - Embed fonts as base64 data URIs or rely on system fonts
   - Keep SVG dimensions in px; renderer will scale based on config

3. **Create thumbnail** (optional but recommended):
   - Generate a 200×126px PNG preview
   - Store at `resources/idcards/thumbs/{layout_key}.png`
   - Used in template picker UI

4. **Register in config**: Add entry to `config/id-cards.php`:

```php
'presets' => [
    'your-new-layout' => [
        'name'      => 'Your Layout Name',
        'layout'    => 'your-new-layout',  // Must match directory name
        'has_back'  => true,               // Whether back.svg exists
        'thumbnail' => 'idcards/thumbs/your-new-layout.png',
        'colors'    => [
            'primary'   => '#1E3A5F',
            'secondary' => '#FFFFFF',
            'accent'    => '#4A90D9'
        ],
    ],
],
```

5. **Test**:
   - Admin panel → Create template from preset
   - Issue a test card to a member
   - Verify front/back render correctly
   - Check photo, colors, and text substitution

### Example: horizontal-photo-left

The shipped `horizontal-photo-left` layout:
- Front: Photo on left (120×150px), name/member_code/validity on right, primary color header
- Back: QR code center, organization info footer
- SVG uses `<image href="{{photo}}" />` for photo, `<text>` for fields
- Colors applied via `style="fill:{{primary}}"`

## Configuration

### Environment variables

```
# ID card renderer driver (imagick, fake for testing)
ID_CARD_RENDERER_DRIVER=imagick

# Imagick device scale factor (1–4; default 2 = 2x resolution for crisper output)
ID_CARD_RENDER_SCALE=2
```

### Config files

- **`config/id-cards.php`**: Presets, colors, layout paths
- **`config/app.php`**: Queue driver (must support `renders` queue)

### Runtime requirements

- Imagick PHP extension (`php-imagick`)
- librsvg (via `librsvg2-bin` or equivalent) for SVG decoding
- Queue worker running on `renders` queue: `php artisan queue:listen renders`

## Operational notes

### Queue worker

Start a dedicated worker for the `renders` queue:

```bash
php artisan queue:listen renders --tries=1 --timeout=60
```

- `tries=1` — do not retry on failure (logs and marks issue `render_status='failed'`)
- `timeout=60` — ID cards should render in <10s; timeout guards against hung processes

For production, add to `docker/php/supervisord.conf`:

```ini
[program:renders-queue]
command=php /app/artisan queue:listen renders --tries=1 --timeout=60
autorestart=true
numprocs=1
```

### Cache invalidation

A render is cached by hash of:
- Template ID
- Template `updated_at` timestamp
- Payload (member fields, colors, etc.)

Invalidation happens when:
- **Template updated**: Admin edits colors, dimensions, layout → `updated_at` increments → next issue gets fresh render
- **Member fields change**: Payload hash changes → fresh render on next issue
- **Manual re-render**: Admin clicks "Re-render" button → forces new job, same payload, new hash due to `updated_at` timestamp

### Retrying failed renders

When `render_status='failed'`:

- **UI**: Red badge + retry button (dispatches new `RenderIdCardJob` with same `issueId`)
- **CLI**: 
  ```bash
  php artisan id-cards:retry-failed [--issue-id=123] [--template-id=456]
  ```

### Clearing failed bulk renders

If a bulk operation has failures, retry or delete via:

```bash
# Delete all failed issues for a template
php artisan id-cards:delete-failed --template-id=456

# List failed issues
php artisan id-cards:list-failed --template-id=456
```

## Troubleshooting

### Missing layout (404)

**Error**: `ID card layout not found: {layout_key}/front.svg`

**Cause**: SVG file does not exist at expected path or layout_key mismatch.

**Fix**:
- Verify `front.svg` exists at `resources/idcards/layouts/{layout_key}/`
- Check config `config/id-cards.php` for correct `layout` value
- Reload queue worker after adding new files

### Imagick SVG decode error

**Error**: `Failed to render ID card via Imagick: not authorized 'image.svg'` or `readImageBlob() — attempt to perform an operation not allowed`

**Cause**: librsvg not installed or ImageMagick policy blocks SVG.

**Fix**:
- Install librsvg2: `apt-get install librsvg2-bin`
- Check ImageMagick policy at `/etc/ImageMagick-6/policy.xml` — ensure SVG not blocked:
  ```xml
  <!-- Should be removed or set to read-write, not none -->
  <policy domain="coder" rights="none" pattern="SVG" />
  ```
- Restart PHP-FPM and queue worker

### Photo not rendering

**Error**: Photo placeholder shows blank or placeholder.

**Cause**: Photo URL unresolvable or MIME type not detected.

**Fix**:
- Verify photo URL is publicly accessible (Renderer tries `file_get_contents($url)`)
- Check MIME type detected correctly: `finfo_buffer()` must identify JPEG/PNG
- If photo is a data URI already, pass as-is (Renderer detects `data:` prefix)

### Timeout errors

**Error**: `Maximum execution time exceeded` or `timeout waiting for render`

**Cause**: Large SVG, slow Imagick, or network latency.

**Fix**:
- Reduce image resolution: lower `ID_CARD_RENDER_SCALE` (2 → 1)
- Optimize SVG: remove unnecessary elements, flatten complex groups
- Increase queue timeout: `--timeout=90` in supervisor config
- Check Imagick performance: test locally with `php artisan tinker` and `Imagick::render()`

## See also

- Design spec: `docs/superpowers/specs/2026-05-14-cert-idcard-overhaul-design.md`
- Implementation plan: `docs/superpowers/plans/2026-05-14-cert-idcard-overhaul.md`
- Service: `app/Services/IdCards/`
- Models: `app/Models/IdCardTemplate.php`, `app/Models/IdCardIssue.php`
- Jobs: `app/Jobs/IdCards/RenderIdCardJob.php`
