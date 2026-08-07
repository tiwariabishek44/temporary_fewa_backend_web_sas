<!-- docs/30-modules/certificates.md -->
# Certificates

## Overview

The Certificate module allows admins to design templates, issue certificates to members and other roles, and asynchronously render them as PNG and PDF. Each template defines a layout (Blade view), dimensions, and configurable fields (title, recipient name, validity dates, signatures). Renders are cached by template version and payload hash to avoid redundant re-generation.

Certificates fit into the SaaS as a credential mechanism: cooperatives and clubs issue completion, achievement, or membership certificates. The system supports bulk generation and individual re-renders, with PDF storage for archival.

## Architecture

The render pipeline is:

1. Admin creates or selects a template with layout, colors, dimensions, and field definitions → stored in `certificate_templates` table
2. Admin navigates to Certificate Generator, selects template and recipient(s), fills payload (name, dates, etc.) → creates `CertificateIssue` rows with `render_status='pending'`
3. Livewire component dispatches `RenderCertificateJob` to the `renders` queue
4. Queue worker picks up the job and invokes `app/Services/Certificates/Renderer::renderWithPdf()`
5. Renderer determines view path:
   - If template `source='preset'` and `layout_key` set: use named layout view `certificates.layouts.{layout_key}`
   - Else: use legacy view `certificates.render` (for custom/migrated templates)
6. Renderer renders HTML from Blade, passing template context (fields, colors, background/logo/seal files as base64 data URIs)
7. `SnappyRendererDriver` (configured by `CERTIFICATE_RENDERER_DRIVER=snappy`) processes HTML:
   - **PDF path**: wkhtmltopdf (via Snappy/Barryvdh) renders HTML → PDF binary
   - **PNG path**: Imagick decodes PDF[0] (first page) → PNG at device scale factor (`CERTIFICATE_RENDER_SCALE`, default 2)
8. Job calls `IssueService::finalize()` to store PNG as a `File` record, linked to the issue
9. Job stores PDF as separate `File` record in `private` disk under `certificates/issues/{issueId}/{serial}.pdf`
10. Job writes `cache_hash` (SHA256 of template ID + updated_at + payload) to signal readiness
11. Livewire component polls `CertificateIssue::render_status` every 1-2s and shows preview once `render_status='ready'`
12. Admin can download PNG (preview) or PDF (archival)

### Template lifecycle

- **Create**: Admin design form specifies layout (preset or custom), fields, colors, dimensions, optional background/logo/seal/signature files
- **Update**: Template `updated_at` increments; in-flight issues ignore the change; new/re-queued issues use fresh render
- **Delete**: Cascades to issues; file cleanup is cascaded via File foreign keys

### PDF storage

PDF files are stored in the `private` disk (not publicly accessible) to protect credentials. Each issue stores:
- `png_file_id` → preview image
- `pdf_file_id` → full certificate PDF (for download, printing, archival)

## How to add a new layout

### Directory structure

Preset layouts live under `resources/views/certificates/layouts/{layout_key}.blade.php`:

```
resources/views/certificates/
├── layouts/
│   ├── classic-bordered.blade.php
│   ├── modern-minimal.blade.php
│   └── your-new-layout.blade.php
└── render.blade.php (legacy custom template view)
```

### Steps

1. **Design Blade view**: Create a responsive HTML/CSS layout. The view receives context:

```php
$template       // CertificateTemplate model
$fields         // Collection of CertificateTemplateField (ordered by order_index)
$payload        // Array of {field_key => value}
$width, $height // Pixel dimensions (e.g., 1200×1600)
$colors         // Template colors (primary, secondary, accent)
$backgroundUri  // Background file as base64 data URI (null if no background)
$logoUri        // Logo file as data URI (null if none)
$sealUri        // Seal/stamp file as data URI (null if none)
$chiefUri       // Chief Secretary signature as data URI (null if none)
$presidentUri   // President signature as data URI (null if none)
```

2. **Blade template example**:

```blade
<div style="width: {{ $width }}px; height: {{ $height }}px; position: relative; overflow: hidden;">
  @if ($backgroundUri)
    <img src="{{ $backgroundUri }}" style="position: absolute; width: 100%; height: 100%; top: 0; left: 0;" />
  @endif

  <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); text-align: center; color: {{ $colors['primary'] ?? '#000' }};">
    <h1 style="font-size: 48px; margin: 0;">Certificate of Achievement</h1>
    <p style="font-size: 24px;">This certifies that</p>
    <p style="font-size: 32px; font-weight: bold;">{{ $payload['recipient_name'] ?? '' }}</p>
    <p style="font-size: 18px;">has successfully completed the program</p>
  </div>

  @if ($sealUri)
    <img src="{{ $sealUri }}" style="position: absolute; bottom: 50px; left: 50px; width: 120px; height: 120px;" />
  @endif
</div>
```

3. **Best practices**:
   - Use absolute positioning for images (seal, president, chief signature)
   - Embed fonts via CSS `@font-face` with base64-encoded TTF/WOFF
   - Set explicit px dimensions (wkhtmltopdf requires hard dimensions, no responsive units)
   - Use `{{ htmlspecialchars($payload['field'], ENT_QUOTES, 'UTF-8') }}` to escape user input
   - Test with multi-line text (wrap text in containers with max-width)
   - Use `print` CSS media queries carefully (wkhtmltopdf may not honor them fully)

4. **Register in seeder**: Add to `database/seeders/CertificateLayoutPresetsSeeder.php` (or create templates via admin UI):

```php
CertificateTemplate::create([
    'tenant_id'   => $tenantId,
    'name_en'     => 'Your Layout Name',
    'name_ne'     => 'तपाईंको लेआउट नाम',
    'layout_key'  => 'your-new-layout',  // Must match file name (without .blade.php)
    'source'      => 'preset',            // 'preset' or 'custom'
    'width'       => 1200,
    'height'      => 1600,
    // ... additional config
]);
```

5. **Test**:
   - Admin panel → Create template from preset or custom
   - Issue a test certificate
   - Verify HTML renders correctly, PDF/PNG both appear
   - Check field substitution, colors, and signature placement
   - Validate PDF download works and is readable

### Example: classic-bordered

The shipped `classic-bordered` layout:
- Bordered frame with primary color
- Centered title ("Certificate of Achievement")
- Dynamic fields mapped to placeholder text (recipient name, date, authority)
- Seal/signature images positioned at bottom left/right
- Background image if provided

## Configuration

### Environment variables

```
# Certificate renderer driver (snappy, fake for testing)
CERTIFICATE_RENDERER_DRIVER=snappy

# Snappy device scale factor (1–4; default 2 = 2x resolution for crisper output)
CERTIFICATE_RENDER_SCALE=2

# wkhtmltopdf binary path (Snappy auto-detects if omitted)
WKHTMLTOPDF_BINARY=/usr/local/bin/wkhtmltopdf
```

### Config files

- **`config/certificates.php`**: Renderer driver config
- **`config/snappy.php`**: Barryvdh/Snappy options (PDF margins, page size, etc.)
- **`config/app.php`**: Queue driver (must support `renders` queue)

### Runtime requirements

- Imagick PHP extension (`php-imagick`)
- wkhtmltopdf binary (`wkhtmltopdf` package or Barryvdh wrapper)
- Qt5 libraries (required by wkhtmltopdf: `libqt5gui5`, `libqt5core5a`, etc.)
- Queue worker running on `renders` queue: `php artisan queue:listen renders`

## Operational notes

### Queue worker

Start a dedicated worker for the `renders` queue:

```bash
php artisan queue:listen renders --tries=1 --timeout=90
```

- `tries=1` — do not retry on failure (logs and marks issue `render_status='failed'`)
- `timeout=90` — certificates may take longer to render than ID cards (wkhtmltopdf overhead); allow more time

For production, add to `docker/php/supervisord.conf`:

```ini
[program:renders-queue]
command=php /app/artisan queue:listen renders --tries=1 --timeout=90
autorestart=true
numprocs=1
```

### Cache invalidation

A render is cached by hash of:
- Template ID
- Template `updated_at` timestamp
- Payload (field values, dates, etc.)

Invalidation happens when:
- **Template updated**: Admin edits colors, fields, layout → `updated_at` increments → next issue gets fresh render
- **Field values change**: Payload hash changes → fresh render on next issue
- **Manual re-render**: Admin clicks "Re-render" button → forces new job with new hash due to `updated_at`

### Retrying failed renders

When `render_status='failed'`:

- **UI**: Red badge + retry button (dispatches new `RenderCertificateJob` with same `issueId`)
- **CLI**:
  ```bash
  php artisan certificates:retry-failed [--issue-id=123] [--template-id=456]
  ```

### Clearing failed bulk renders

If a bulk operation has failures, retry or delete via:

```bash
# Delete all failed issues for a template
php artisan certificates:delete-failed --template-id=456

# List failed issues
php artisan certificates:list-failed --template-id=456

# Re-render all failed for a template
php artisan certificates:retry-bulk --template-id=456
```

### PDF storage cleanup

PDFs are stored in `storage/app/private/certificates/issues/`. Implement retention policy:

```bash
# Delete PDFs older than 1 year
find storage/app/private/certificates/issues -name "*.pdf" -mtime +365 -delete
```

Or create an artisan command with `Storage::disk('private')->delete(...)` for database-aware cleanup.

## Troubleshooting

### Missing layout (404)

**Error**: `View [certificates.layouts.{layout_key}] not found`

**Cause**: Blade file does not exist at `resources/views/certificates/layouts/{layout_key}.blade.php`.

**Fix**:
- Verify file exists with correct name
- Check config `certificate_templates.layout_key` matches filename (without .blade.php)
- Reload queue worker after adding new layouts

### wkhtmltopdf timeout

**Error**: `Failed to render certificate via wkhtmltopdf: Signal 9` or `timeout waiting for render`

**Cause**: wkhtmltopdf hangs on complex HTML or missing Qt libraries.

**Fix**:
- Ensure Qt5 libraries installed: `apt-get install libqt5gui5 libqt5core5a`
- Simplify HTML: remove animations, JS, complex CSS
- Increase queue timeout: `--timeout=120` in supervisor config
- Check wkhtmltopdf manually:
  ```bash
  echo '<p>Test</p>' | wkhtmltopdf - /tmp/test.pdf
  ```

### PDF to PNG conversion fails (Imagick)

**Error**: `Failed to rasterise PDF to PNG: unable to open image 'Magick: COLORSPACE_UNDEFINED'`

**Cause**: Imagick cannot decode PDF or ghostscript missing.

**Fix**:
- Install ghostscript: `apt-get install ghostscript`
- Verify ImageMagick policy allows PDF: check `/etc/ImageMagick-6/policy.xml` for PDF block
- Test conversion manually:
  ```bash
  convert test.pdf[0] -density 150x150 test.png
  ```

### Field substitution shows raw template text

**Error**: Payload field `{{ $payload['field'] }}` appears as literal text in PDF.

**Cause**: Template not rendering Blade syntax (using wrong view or caching issue).

**Fix**:
- Verify view is Blade (`.blade.php` extension)
- Clear view cache: `php artisan view:clear`
- Check template `source` and `layout_key` in database
- Test view compilation: `php artisan tinker → view('certificates.layouts.your-layout', [...])→render()`

### PNG preview blank or white

**Error**: PNG shows as blank or solid white.

**Cause**: Imagick resolution too low or background color issue.

**Fix**:
- Increase `CERTIFICATE_RENDER_SCALE`: 2 → 3 or 4
- Check PNG storage: verify file size > 10KB (blank PNGs are small)
- Inspect PDF directly (test PNG generation separately from PDF)

## See also

- Design spec: `docs/superpowers/specs/2026-05-14-cert-idcard-overhaul-design.md`
- Implementation plan: `docs/superpowers/plans/2026-05-14-cert-idcard-overhaul.md`
- Service: `app/Services/Certificates/`
- Models: `app/Models/CertificateTemplate.php`, `app/Models/CertificateIssue.php`
- Jobs: `app/Jobs/Certificates/RenderCertificateJob.php`
- Seeder: `database/seeders/CertificateLayoutPresetsSeeder.php`
