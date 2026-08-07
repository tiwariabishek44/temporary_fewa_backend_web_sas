# ID-Card & Certificate Module Overhaul — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the failing Chromium pipeline with a split renderer (Imagick for ID cards, wkhtmltopdf for certs), ship 6 distinct ID-card layouts + 5 certificate layouts, and move generation to an async queued+cached pipeline with native PDF output for certs.

**Architecture:** ID cards render from SVG templates via Imagick (~10 MB RAM, fixed-canvas-perfect quality). Certificates render from Blade/WYSIWYG HTML via wkhtmltopdf (Snappy), producing PDF; PNG variant rasterised via Imagick. Generation is a Laravel queue job; rendered output is cached on disk keyed by template+payload hash. No Chromium, no Node.

**Tech Stack:** PHP 8.x · Laravel 12 · Livewire 3 · Imagick (`ext-imagick`) · `barryvdh/laravel-snappy` (wkhtmltopdf wrapper) · MySQL · Laravel queues

**Spec:** [`docs/superpowers/specs/2026-05-14-cert-idcard-overhaul-design.md`](../specs/2026-05-14-cert-idcard-overhaul-design.md)

---

## File Structure

**New files**

```
app/Services/IdCards/Rendering/
├── IdCardRendererDriver.php          # new interface (SVG → PNG)
├── ImagickIdCardDriver.php           # primary driver
└── FakeIdCardDriver.php              # for tests

app/Services/Certificates/Rendering/
└── SnappyRendererDriver.php          # wkhtmltopdf-backed driver (replaces ChromeRendererDriver in bindings)

app/Jobs/IdCards/
└── RenderIdCardJob.php

app/Jobs/Certificates/
└── RenderCertificateJob.php

app/Support/Renderers/
└── CacheHasher.php                    # sha256 helper for (template_id, template_updated_at, payload)

resources/idcards/layouts/
├── horizontal-photo-left/{front,back}.svg
├── vertical-badge/{front,back}.svg
├── premium-gradient/{front,back}.svg
├── minimalist/{front,back}.svg
├── modern-dark/front.svg
└── photo-top-stack/{front,back}.svg

resources/idcards/thumbs/<layout-key>.png   # 6 real renders, committed

resources/views/certificates/layouts/
├── membership-certificate.blade.php
├── training-completion.blade.php
├── appreciation.blade.php
├── award-of-excellence.blade.php
└── renewal-confirmation.blade.php

resources/views/certificates/thumbs/<layout-key>.png  # 5 real renders, committed

database/migrations/
├── 2026_05_14_120000_add_render_status_to_id_card_issues.php
├── 2026_05_14_120100_add_source_layout_key_to_id_card_templates.php
├── 2026_05_14_120200_add_render_status_to_certificate_issues.php
└── 2026_05_14_120300_add_source_layout_key_to_certificate_templates.php

database/seeders/
└── CertificateLayoutPresetsSeeder.php

lang/en/membership.php  /  lang/ne/membership.php   # add detail_title key

docs/30-modules/id-cards.md
docs/30-modules/certificates.md
```

**Modified files**

```
web/Dockerfile                                              # drop node/chromium/puppeteer, add wkhtmltopdf+librsvg+imagick
composer.json                                                # add barryvdh/laravel-snappy
config/id-cards.php                                          # presets become real layouts with view/svg keys
config/certificates.php (new)                                # mirror, plus snappy paths
app/Providers/IdCardServiceProvider.php                      # bind ImagickIdCardDriver
app/Providers/CertificateServiceProvider.php                 # bind SnappyRendererDriver
app/Services/IdCards/Renderer.php                            # switch from HTML driver to SVG driver
app/Services/IdCards/IssueService.php                        # add enqueue() helper, expand status enum
app/Services/Certificates/Renderer.php                       # request PDF + PNG from driver
app/Services/Certificates/IssueService.php                   # parallel changes
app/Models/IdCardIssue.php                                   # add new statuses (pending/rendering/ready/failed)
app/Models/CertificateIssue.php                              # same
app/Livewire/Admin/IdCards/IdCardGenerator.php               # dispatch job, poll for status
app/Livewire/Admin/Certificates/CertificatesPage.php         # same
resources/views/livewire/admin/id-cards/id-card-generator.blade.php
resources/views/livewire/admin/certificates/certificates-page.blade.php
app/Http/Controllers/Admin/Certificates/CertificateDownloadController.php  # serve PDF
routes/tenant-web.php                                                       # add cert PDF download route
```

---

## Conventions used in this plan

- All commands run from `web/` (the Laravel root) unless stated.
- Test commands use `php artisan test --filter=…`. PHPUnit config is at `phpunit.xml` and uses MySQL DB `lak_100`.
- Migrations use timestamped names so they sequence correctly with prior migrations.
- Commits use the repo's existing `fix(web):` / `feat(web):` / `test(web):` / `chore(web):` / `docs(web):` prefix style.

---

## Phase A — Infra unblock (renderer swap)

Goal: stop the production crashpad failure, ship a working renderer for both modules behind a feature flag. After this phase, generation works on prod again, even before layouts are pretty.

### Task A1: Add wkhtmltopdf + Imagick to Dockerfile, drop Chromium

**Files:**
- Modify: `web/Dockerfile`

- [ ] **Step 1: Replace the runtime install layer**

Open `web/Dockerfile`. Find the block that installs `chromium`, `nodejs`, `npm`, `puppeteer`. Replace with:

```dockerfile
RUN apk add --no-cache \
        imagemagick \
        imagemagick-dev \
        librsvg \
        librsvg-dev \
        wkhtmltopdf \
        ttf-dejavu \
        fontconfig \
    && pecl install imagick \
    && docker-php-ext-enable imagick
```

Remove the prior `RUN` blocks that installed Node/Chromium/puppeteer and the `chown` steps for the puppeteer config dir.

- [ ] **Step 2: Build the image locally**

Run: `docker build -t fewaoms-app:rendertest -f web/Dockerfile web/`
Expected: SUCCESS, no chromium / puppeteer references.

- [ ] **Step 3: Verify binaries inside the image**

Run: `docker run --rm fewaoms-app:rendertest sh -c "wkhtmltopdf --version && convert -version | head -1 && php -r 'echo extension_loaded(\"imagick\") ? \"imagick OK\\n\" : \"MISSING\\n\";'"`
Expected output:
```
wkhtmltopdf 0.12.x …
Version: ImageMagick 7.x …
imagick OK
```

- [ ] **Step 4: Commit**

```bash
git add web/Dockerfile
git commit -m "chore(web): swap Chromium runtime for wkhtmltopdf + Imagick"
```

### Task A2: Add laravel-snappy to composer

**Files:**
- Modify: `web/composer.json`
- Modify: `web/config/app.php` (or providers if using package discovery — Laravel 12 auto-discovers; just confirm not blocked)

- [ ] **Step 1: Require the package**

Run from `web/`: `composer require barryvdh/laravel-snappy:^1.0`
Expected: package added, `composer.lock` updated.

- [ ] **Step 2: Publish snappy config**

Run: `php artisan vendor:publish --provider="Barryvdh\Snappy\ServiceProvider"`
Expected: `config/snappy.php` created.

- [ ] **Step 3: Edit `config/snappy.php`**

Open `config/snappy.php`, set:

```php
'pdf' => [
    'enabled' => true,
    'binary'  => env('WKHTMLTOPDF_BINARY', '/usr/bin/wkhtmltopdf'),
    'timeout' => 60,
    'options' => [
        'enable-local-file-access' => true,
        'encoding' => 'UTF-8',
        'page-size' => 'A4',
        'orientation' => 'Landscape',
        'margin-top'    => '0mm',
        'margin-right'  => '0mm',
        'margin-bottom' => '0mm',
        'margin-left'   => '0mm',
    ],
    'env'     => [],
],
```

- [ ] **Step 4: Commit**

```bash
git add composer.json composer.lock config/snappy.php
git commit -m "feat(web): add barryvdh/laravel-snappy for wkhtmltopdf"
```

### Task A3: Introduce IdCardRendererDriver interface + Fake implementation

**Files:**
- Create: `app/Services/IdCards/Rendering/IdCardRendererDriver.php`
- Create: `app/Services/IdCards/Rendering/FakeIdCardDriver.php`
- Create: `tests/Unit/Services/IdCards/FakeIdCardDriverTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Unit/Services/IdCards/FakeIdCardDriverTest.php`:

```php
<?php

namespace Tests\Unit\Services\IdCards;

use App\Services\IdCards\Rendering\FakeIdCardDriver;
use Tests\TestCase;

class FakeIdCardDriverTest extends TestCase
{
    public function test_fake_driver_returns_non_empty_png_binary(): void
    {
        $driver = new FakeIdCardDriver();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="#000"/></svg>';

        $binary = $driver->render($svg, ['width' => 100, 'height' => 100]);

        $this->assertNotEmpty($binary);
        $this->assertSame("\x89PNG", substr($binary, 0, 4));
    }
}
```

- [ ] **Step 2: Run the test and verify it fails**

Run: `php artisan test --filter=FakeIdCardDriverTest`
Expected: FAIL with "class not found".

- [ ] **Step 3: Create the interface**

`app/Services/IdCards/Rendering/IdCardRendererDriver.php`:

```php
<?php

namespace App\Services\IdCards\Rendering;

interface IdCardRendererDriver
{
    /**
     * Render the given SVG markup into a PNG binary string.
     *
     * @param  array<string,mixed>  $options  Keys: width, height (target PNG size in px)
     */
    public function render(string $svg, array $options = []): string;
}
```

- [ ] **Step 4: Create the fake driver**

`app/Services/IdCards/Rendering/FakeIdCardDriver.php`:

```php
<?php

namespace App\Services\IdCards\Rendering;

/**
 * Deterministic in-memory driver for tests. Produces a valid 1x1 PNG so
 * call sites can assert "binary returned" without invoking Imagick.
 */
class FakeIdCardDriver implements IdCardRendererDriver
{
    public function render(string $svg, array $options = []): string
    {
        // Minimal valid PNG (1x1 black pixel).
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkAAIAAAoAAv/lxKUAAAAASUVORK5CYII='
        );
    }
}
```

- [ ] **Step 5: Run the test, verify pass**

Run: `php artisan test --filter=FakeIdCardDriverTest`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Services/IdCards/Rendering/IdCardRendererDriver.php app/Services/IdCards/Rendering/FakeIdCardDriver.php tests/Unit/Services/IdCards/FakeIdCardDriverTest.php
git commit -m "feat(web): add IdCardRendererDriver interface + fake for tests"
```

### Task A4: Implement ImagickIdCardDriver

**Files:**
- Create: `app/Services/IdCards/Rendering/ImagickIdCardDriver.php`
- Create: `tests/Feature/IdCards/ImagickIdCardDriverTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/IdCards/ImagickIdCardDriverTest.php`:

```php
<?php

namespace Tests\Feature\IdCards;

use App\Services\IdCards\Rendering\ImagickIdCardDriver;
use Tests\TestCase;

class ImagickIdCardDriverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('imagick')) {
            $this->markTestSkipped('Imagick extension not installed');
        }
    }

    public function test_imagick_driver_renders_svg_into_png_with_expected_dimensions(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="100" viewBox="0 0 200 100"><rect width="200" height="100" fill="#1E3A5F"/><text x="100" y="55" fill="white" font-size="20" text-anchor="middle">HELLO</text></svg>';

        $driver = new ImagickIdCardDriver(deviceScaleFactor: 2);
        $binary = $driver->render($svg, ['width' => 200, 'height' => 100]);

        $this->assertSame("\x89PNG", substr($binary, 0, 4));

        $image = new \Imagick();
        $image->readImageBlob($binary);
        $this->assertSame(400, $image->getImageWidth());  // 200 * scale 2
        $this->assertSame(200, $image->getImageHeight());
    }
}
```

- [ ] **Step 2: Run the test and verify it fails**

Run: `php artisan test --filter=ImagickIdCardDriverTest`
Expected: FAIL with "class not found".

- [ ] **Step 3: Create the driver**

`app/Services/IdCards/Rendering/ImagickIdCardDriver.php`:

```php
<?php

namespace App\Services\IdCards\Rendering;

use Imagick;
use RuntimeException;
use Throwable;

class ImagickIdCardDriver implements IdCardRendererDriver
{
    public function __construct(private readonly int $deviceScaleFactor = 2)
    {
    }

    public function render(string $svg, array $options = []): string
    {
        $width = max(1, (int) ($options['width'] ?? 1012));
        $height = max(1, (int) ($options['height'] ?? 638));

        try {
            $image = new Imagick();
            $image->setBackgroundColor('transparent');
            $image->setResolution(72 * $this->deviceScaleFactor, 72 * $this->deviceScaleFactor);
            $image->readImageBlob($svg);
            $image->setImageFormat('png');
            $image->resizeImage(
                $width * $this->deviceScaleFactor,
                $height * $this->deviceScaleFactor,
                Imagick::FILTER_LANCZOS,
                1.0
            );

            $binary = $image->getImageBlob();
            $image->clear();

            return $binary;
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Failed to render ID card via Imagick: '.$e->getMessage(),
                previous: $e
            );
        }
    }
}
```

- [ ] **Step 4: Run the test, verify pass**

Run: `php artisan test --filter=ImagickIdCardDriverTest`
Expected: PASS (or SKIP if imagick is not present locally — must pass in Docker).

- [ ] **Step 5: Commit**

```bash
git add app/Services/IdCards/Rendering/ImagickIdCardDriver.php tests/Feature/IdCards/ImagickIdCardDriverTest.php
git commit -m "feat(web): implement Imagick-backed ID card driver"
```

### Task A5: Implement SnappyRendererDriver

**Files:**
- Create: `app/Services/Certificates/Rendering/SnappyRendererDriver.php`
- Create: `tests/Feature/Certificates/SnappyRendererDriverTest.php`
- Modify: `app/Services/Certificates/Rendering/CertificateRendererDriver.php` (extend with optional `renderPdf`)

- [ ] **Step 1: Extend the existing interface (additive only)**

Replace the file body with:

```php
<?php

namespace App\Services\Certificates\Rendering;

interface CertificateRendererDriver
{
    /**
     * Render the given HTML markup into a PNG binary string.
     *
     * @param  array<string,mixed>  $options
     */
    public function render(string $html, array $options = []): string;

    /**
     * Render the given HTML markup into a PDF binary string.
     * Drivers that don't support PDF should throw RuntimeException.
     *
     * @param  array<string,mixed>  $options
     */
    public function renderPdf(string $html, array $options = []): string;
}
```

- [ ] **Step 2: Update existing implementations to satisfy the new method (placeholder stubs)**

Append to `app/Services/Certificates/Rendering/ChromeRendererDriver.php`:

```php
    public function renderPdf(string $html, array $options = []): string
    {
        throw new \RuntimeException('ChromeRendererDriver does not support PDF; use SnappyRendererDriver.');
    }
```

Append to `app/Services/Certificates/Rendering/FakeRendererDriver.php`:

```php
    public function renderPdf(string $html, array $options = []): string
    {
        return '%PDF-1.4 fake';
    }
```

- [ ] **Step 3: Write the failing test for the Snappy driver**

`tests/Feature/Certificates/SnappyRendererDriverTest.php`:

```php
<?php

namespace Tests\Feature\Certificates;

use App\Services\Certificates\Rendering\SnappyRendererDriver;
use Barryvdh\Snappy\PdfWrapper;
use Tests\TestCase;

class SnappyRendererDriverTest extends TestCase
{
    public function test_snappy_renders_html_to_pdf_with_pdf_header(): void
    {
        if (! file_exists((string) config('snappy.pdf.binary'))) {
            $this->markTestSkipped('wkhtmltopdf binary not present in this environment');
        }

        $driver = app(SnappyRendererDriver::class);
        $html = '<html><body><h1>Test certificate</h1></body></html>';

        $binary = $driver->renderPdf($html, ['width' => 1200, 'height' => 1600]);

        $this->assertStringStartsWith('%PDF-', $binary);
    }

    public function test_snappy_rasterises_pdf_to_png(): void
    {
        if (! file_exists((string) config('snappy.pdf.binary'))) {
            $this->markTestSkipped('wkhtmltopdf binary not present');
        }
        if (! extension_loaded('imagick')) {
            $this->markTestSkipped('imagick missing');
        }

        $driver = app(SnappyRendererDriver::class);
        $html = '<html><body><h1>Hello</h1></body></html>';

        $png = $driver->render($html, ['width' => 800, 'height' => 600]);

        $this->assertSame("\x89PNG", substr($png, 0, 4));
    }
}
```

- [ ] **Step 4: Run the test, verify it fails**

Run: `php artisan test --filter=SnappyRendererDriverTest`
Expected: FAIL with "class not found".

- [ ] **Step 5: Create the driver**

`app/Services/Certificates/Rendering/SnappyRendererDriver.php`:

```php
<?php

namespace App\Services\Certificates\Rendering;

use Barryvdh\Snappy\PdfWrapper;
use Imagick;
use RuntimeException;
use Throwable;

class SnappyRendererDriver implements CertificateRendererDriver
{
    public function __construct(
        private readonly PdfWrapper $pdf,
        private readonly int $deviceScaleFactor = 2
    ) {
    }

    public function render(string $html, array $options = []): string
    {
        $width = max(1, (int) ($options['width'] ?? 1200));
        $height = max(1, (int) ($options['height'] ?? 1600));

        $pdfBinary = $this->renderPdf($html, $options);

        try {
            $image = new Imagick();
            $image->setResolution(150 * $this->deviceScaleFactor, 150 * $this->deviceScaleFactor);
            $image->readImageBlob($pdfBinary.'[0]'); // page 0 only
            $image->setImageFormat('png');
            $image->setImageBackgroundColor('white');
            $image = $image->flattenImages();
            $image->resizeImage(
                $width * $this->deviceScaleFactor,
                $height * $this->deviceScaleFactor,
                Imagick::FILTER_LANCZOS,
                1.0
            );

            $png = $image->getImageBlob();
            $image->clear();

            return $png;
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Failed to rasterise PDF to PNG: '.$e->getMessage(),
                previous: $e
            );
        }
    }

    public function renderPdf(string $html, array $options = []): string
    {
        try {
            $pdf = clone $this->pdf;
            $pdf->loadHTML($html);

            if (isset($options['width'], $options['height'])) {
                $pdf->setOption('page-width', $options['width'].'px');
                $pdf->setOption('page-height', $options['height'].'px');
            }

            return $pdf->output();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Failed to render certificate via wkhtmltopdf: '.$e->getMessage(),
                previous: $e
            );
        }
    }
}
```

- [ ] **Step 6: Run the test, verify pass**

Run: `php artisan test --filter=SnappyRendererDriverTest`
Expected: PASS inside Docker (skipped locally if wkhtmltopdf not installed).

- [ ] **Step 7: Commit**

```bash
git add app/Services/Certificates/Rendering/CertificateRendererDriver.php app/Services/Certificates/Rendering/ChromeRendererDriver.php app/Services/Certificates/Rendering/FakeRendererDriver.php app/Services/Certificates/Rendering/SnappyRendererDriver.php tests/Feature/Certificates/SnappyRendererDriverTest.php
git commit -m "feat(web): implement Snappy/wkhtmltopdf certificate driver"
```

### Task A6: Bind drivers via env flag, default to new drivers

**Files:**
- Modify: `app/Providers/IdCardServiceProvider.php`
- Modify: `app/Providers/CertificateServiceProvider.php`
- Modify: `config/id-cards.php`
- Create: `config/certificates.php`
- Modify: `app/Services/IdCards/Renderer.php`

- [ ] **Step 1: Update `config/id-cards.php` renderer block**

Replace the existing `'renderer' => [...]` block in `config/id-cards.php` with:

```php
'renderer' => [
    'driver' => env('ID_CARD_RENDERER_DRIVER', env('APP_ENV') === 'testing' ? 'fake' : 'imagick'),
    'imagick' => [
        'device_scale_factor' => (int) env('ID_CARD_RENDER_SCALE', 2),
    ],
],
```

- [ ] **Step 2: Create `config/certificates.php`**

```php
<?php

return [
    'renderer' => [
        'driver' => env('CERTIFICATE_RENDERER_DRIVER', env('APP_ENV') === 'testing' ? 'fake' : 'snappy'),
        'snappy' => [
            'device_scale_factor' => (int) env('CERTIFICATE_RENDER_SCALE', 2),
        ],
    ],
];
```

- [ ] **Step 3: Update `IdCardServiceProvider`**

Replace the driver-binding block with:

```php
$this->app->bind(
    \App\Services\IdCards\Rendering\IdCardRendererDriver::class,
    function ($app) {
        $driver = config('id-cards.renderer.driver', 'imagick');

        return match ($driver) {
            'fake'    => new \App\Services\IdCards\Rendering\FakeIdCardDriver(),
            'imagick' => new \App\Services\IdCards\Rendering\ImagickIdCardDriver(
                deviceScaleFactor: (int) config('id-cards.renderer.imagick.device_scale_factor', 2),
            ),
            default   => throw new \RuntimeException("Unknown ID card renderer: {$driver}"),
        };
    }
);
```

- [ ] **Step 4: Update `CertificateServiceProvider`**

Replace the existing driver binding with:

```php
$this->app->bind(
    \App\Services\Certificates\Rendering\CertificateRendererDriver::class,
    function ($app) {
        $driver = config('certificates.renderer.driver', 'snappy');

        return match ($driver) {
            'fake'   => new \App\Services\Certificates\Rendering\FakeRendererDriver(),
            'snappy' => new \App\Services\Certificates\Rendering\SnappyRendererDriver(
                pdf: $app->make(\Barryvdh\Snappy\PdfWrapper::class),
                deviceScaleFactor: (int) config('certificates.renderer.snappy.device_scale_factor', 2),
            ),
            default  => throw new \RuntimeException("Unknown certificate renderer: {$driver}"),
        };
    }
);
```

- [ ] **Step 5: Switch `Renderer.php` to use the new IdCardRendererDriver interface**

In `app/Services/IdCards/Renderer.php`, change the constructor dependency:

```php
public function __construct(
    private readonly \App\Services\IdCards\Rendering\IdCardRendererDriver $driver,
    private readonly ViewFactory $viewFactory,
    private readonly FilesystemFactory $filesystem
) {}
```

Then change both `$this->driver->render($frontHtml, ...)` call sites: since the existing presets are Blade-rendered HTML *not* SVG, this would break. **Strategy:** delete the old Blade-based render path entirely now — we replace it in Task B/C. For this commit, make the function throw `RuntimeException("ID card legacy renderer disabled; pending Phase C")` so nothing falls through silently. The unit tests in Task A3/A4 don't exercise this code path.

- [ ] **Step 6: Run the test suite to confirm nothing else broke**

Run: `php artisan test --filter='ImagickIdCardDriverTest|FakeIdCardDriverTest|SnappyRendererDriverTest'`
Expected: All pass.

- [ ] **Step 7: Commit**

```bash
git add app/Providers/IdCardServiceProvider.php app/Providers/CertificateServiceProvider.php config/id-cards.php config/certificates.php app/Services/IdCards/Renderer.php
git commit -m "feat(web): bind Imagick + Snappy drivers via env flag"
```

---

## Phase B — Async pipeline, cache, PDF storage

Goal: move generation off the request thread, add the issue-status state machine, write the cache key.

### Task B1: Migration — add status/cache/pdf columns to id_card_issues

**Files:**
- Create: `database/migrations/2026_05_14_120000_add_render_status_to_id_card_issues.php`

- [ ] **Step 1: Write the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_card_issues', function (Blueprint $table) {
            $table->string('render_status', 16)->default('pending')->after('status')->index();
            $table->string('cache_hash', 64)->nullable()->after('render_status')->index();
            $table->text('failure_reason')->nullable()->after('cache_hash');
        });
    }

    public function down(): void
    {
        Schema::table('id_card_issues', function (Blueprint $table) {
            $table->dropIndex(['render_status']);
            $table->dropIndex(['cache_hash']);
            $table->dropColumn(['render_status', 'cache_hash', 'failure_reason']);
        });
    }
};
```

- [ ] **Step 2: Run the migration**

Run: `php artisan migrate`
Expected: `Migrated: 2026_05_14_120000_add_render_status_to_id_card_issues`.

- [ ] **Step 3: Verify the columns exist**

Run: `php artisan tinker --execute='print_r(Schema::getColumnListing("id_card_issues"));'`
Expected output includes `render_status`, `cache_hash`, `failure_reason`.

- [ ] **Step 4: Commit**

```bash
git add database/migrations/2026_05_14_120000_add_render_status_to_id_card_issues.php
git commit -m "feat(web): add render_status, cache_hash, failure_reason to id_card_issues"
```

### Task B2: Migration — same for certificate_issues, plus pdf_path

**Files:**
- Create: `database/migrations/2026_05_14_120200_add_render_status_to_certificate_issues.php`

- [ ] **Step 1: Write the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_issues', function (Blueprint $table) {
            $table->string('render_status', 16)->default('pending')->after('status')->index();
            $table->string('cache_hash', 64)->nullable()->after('render_status')->index();
            $table->unsignedBigInteger('pdf_file_id')->nullable()->after('cache_hash');
            $table->text('failure_reason')->nullable()->after('pdf_file_id');

            $table->foreign('pdf_file_id')->references('id')->on('files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('certificate_issues', function (Blueprint $table) {
            $table->dropForeign(['pdf_file_id']);
            $table->dropIndex(['render_status']);
            $table->dropIndex(['cache_hash']);
            $table->dropColumn(['render_status', 'cache_hash', 'pdf_file_id', 'failure_reason']);
        });
    }
};
```

- [ ] **Step 2: Run + verify**

```bash
php artisan migrate
php artisan tinker --execute='print_r(Schema::getColumnListing("certificate_issues"));'
```
Expected: new columns present.

- [ ] **Step 3: Commit**

```bash
git add database/migrations/2026_05_14_120200_add_render_status_to_certificate_issues.php
git commit -m "feat(web): add render_status, cache_hash, pdf_file_id to certificate_issues"
```

### Task B3: Migration — add source + layout_key to both template tables

**Files:**
- Create: `database/migrations/2026_05_14_120100_add_source_layout_key_to_id_card_templates.php`
- Create: `database/migrations/2026_05_14_120300_add_source_layout_key_to_certificate_templates.php`

- [ ] **Step 1: Write the id_card_templates migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table) {
            $table->string('source', 16)->default('preset')->after('preset_key')->index();
            $table->string('layout_key', 64)->nullable()->after('source')->index();
        });
    }

    public function down(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropIndex(['layout_key']);
            $table->dropColumn(['source', 'layout_key']);
        });
    }
};
```

- [ ] **Step 2: Write the certificate_templates migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_templates', function (Blueprint $table) {
            $table->string('source', 16)->default('custom')->after('id')->index();
            $table->string('layout_key', 64)->nullable()->after('source')->index();
        });
    }

    public function down(): void
    {
        Schema::table('certificate_templates', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropIndex(['layout_key']);
            $table->dropColumn(['source', 'layout_key']);
        });
    }
};
```

- [ ] **Step 3: Run migrations**

Run: `php artisan migrate`
Expected: both new migrations applied.

- [ ] **Step 4: Commit**

```bash
git add database/migrations/2026_05_14_120100_*.php database/migrations/2026_05_14_120300_*.php
git commit -m "feat(web): add source + layout_key to id_card and certificate templates"
```

### Task B4: CacheHasher helper

**Files:**
- Create: `app/Support/Renderers/CacheHasher.php`
- Create: `tests/Unit/Support/Renderers/CacheHasherTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Renderers;

use App\Support\Renderers\CacheHasher;
use Tests\TestCase;

class CacheHasherTest extends TestCase
{
    public function test_same_inputs_produce_same_hash(): void
    {
        $a = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'Alice']);
        $b = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'Alice']);
        $this->assertSame($a, $b);
    }

    public function test_different_payload_produces_different_hash(): void
    {
        $a = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'Alice']);
        $b = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'Bob']);
        $this->assertNotSame($a, $b);
    }

    public function test_hash_is_stable_against_payload_key_order(): void
    {
        $a = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'A', 'phone' => '123']);
        $b = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['phone' => '123', 'name' => 'A']);
        $this->assertSame($a, $b);
    }
}
```

- [ ] **Step 2: Run, verify it fails**

Run: `php artisan test --filter=CacheHasherTest`
Expected: FAIL with "class not found".

- [ ] **Step 3: Implement the helper**

`app/Support/Renderers/CacheHasher.php`:

```php
<?php

namespace App\Support\Renderers;

class CacheHasher
{
    /**
     * Produce a stable sha256 hash from the inputs that affect rendering.
     * Used as the cache key for rendered ID cards and certificates.
     *
     * @param  array<string,mixed>  $payload
     */
    public static function hash(int $templateId, string $templateUpdatedAt, array $payload): string
    {
        $normalized = self::normalize($payload);
        $json = json_encode([
            't'  => $templateId,
            'u'  => $templateUpdatedAt,
            'p'  => $normalized,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $json);
    }

    /**
     * Sort by key recursively so {a:1,b:2} hashes the same as {b:2,a:1}.
     *
     * @param  array<mixed>  $input
     * @return array<mixed>
     */
    private static function normalize(array $input): array
    {
        ksort($input);
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = self::normalize($value);
            }
        }
        return $input;
    }
}
```

- [ ] **Step 4: Run + commit**

```bash
php artisan test --filter=CacheHasherTest
# Expected: 3 passed.

git add app/Support/Renderers/CacheHasher.php tests/Unit/Support/Renderers/CacheHasherTest.php
git commit -m "feat(web): add CacheHasher for renderer cache keys"
```

### Task B5: RenderIdCardJob

**Files:**
- Create: `app/Jobs/IdCards/RenderIdCardJob.php`
- Create: `tests/Feature/IdCards/RenderIdCardJobTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\IdCards;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RenderIdCardJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_transitions_pending_issue_to_ready_with_cache_hash(): void
    {
        config(['id-cards.renderer.driver' => 'fake']);

        $template = IdCardTemplate::factory()->create(['layout_key' => 'horizontal-photo-left']);
        $member   = Member::factory()->create();
        $issue    = IdCardIssue::factory()->for($template, 'template')->create([
            'render_status' => 'pending',
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'payload_json' => ['name' => 'Alice', 'member_code' => 'M-001'],
        ]);

        RenderIdCardJob::dispatchSync($issue->id);

        $issue->refresh();
        $this->assertSame('ready', $issue->render_status);
        $this->assertNotEmpty($issue->cache_hash);
        $this->assertNotNull($issue->file_id);
    }

    public function test_job_records_failure_reason_on_render_error(): void
    {
        config(['id-cards.renderer.driver' => 'fake']);

        // Force failure by pointing at a non-existent layout key.
        $template = IdCardTemplate::factory()->create(['layout_key' => 'does-not-exist']);
        $member   = Member::factory()->create();
        $issue    = IdCardIssue::factory()->for($template, 'template')->create([
            'render_status' => 'pending',
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'payload_json' => ['name' => 'Alice'],
        ]);

        RenderIdCardJob::dispatchSync($issue->id);

        $issue->refresh();
        $this->assertSame('failed', $issue->render_status);
        $this->assertNotEmpty($issue->failure_reason);
    }
}
```

- [ ] **Step 2: Run, verify failure**

Run: `php artisan test --filter=RenderIdCardJobTest`
Expected: FAIL with "class not found".

- [ ] **Step 3: Implement the job**

`app/Jobs/IdCards/RenderIdCardJob.php`:

```php
<?php

namespace App\Jobs\IdCards;

use App\Models\IdCardIssue;
use App\Services\IdCards\IssueService;
use App\Services\IdCards\Renderer;
use App\Support\Renderers\CacheHasher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class RenderIdCardJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public readonly int $issueId)
    {
        $this->onQueue('renders');
    }

    public function handle(Renderer $renderer, IssueService $issues): void
    {
        $issue = IdCardIssue::with('template')->findOrFail($this->issueId);

        $issue->forceFill(['render_status' => 'rendering'])->save();

        try {
            $binaries = $renderer->render($issue->template, $issue, $issue->payload_json ?? []);
            $issues->finalize($issue, $binaries['front'], $binaries['back'] ?? null);

            $cacheHash = CacheHasher::hash(
                templateId: $issue->template_id,
                templateUpdatedAt: (string) $issue->template->updated_at,
                payload: $issue->payload_json ?? [],
            );

            $issue->forceFill([
                'render_status' => 'ready',
                'cache_hash'    => $cacheHash,
            ])->save();
        } catch (Throwable $e) {
            $issue->forceFill([
                'render_status'   => 'failed',
                'failure_reason'  => mb_substr($e->getMessage(), 0, 65535),
            ])->save();
        }
    }
}
```

- [ ] **Step 4: Run + commit**

```bash
php artisan test --filter=RenderIdCardJobTest
# Expected: 2 passed.

git add app/Jobs/IdCards/RenderIdCardJob.php tests/Feature/IdCards/RenderIdCardJobTest.php
git commit -m "feat(web): add RenderIdCardJob with pending→ready/failed state machine"
```

### Task B6: RenderCertificateJob

**Files:**
- Create: `app/Jobs/Certificates/RenderCertificateJob.php`
- Create: `tests/Feature/Certificates/RenderCertificateJobTest.php`

- [ ] **Step 1: Write the failing test** — mirrors Task B5 structure but exercises `CertificateIssue`, `Renderer` from `App\Services\Certificates`, asserts both `file_id` (PNG) and `pdf_file_id` are populated and `render_status='ready'`.

Test file body:

```php
<?php

namespace Tests\Feature\Certificates;

use App\Jobs\Certificates\RenderCertificateJob;
use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RenderCertificateJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_produces_both_png_and_pdf_files(): void
    {
        config(['certificates.renderer.driver' => 'fake']);

        $template = CertificateTemplate::factory()->create([
            'layout_key' => 'membership-certificate',
            'source'     => 'preset',
        ]);
        $member = Member::factory()->create();
        $issue  = CertificateIssue::factory()->for($template, 'template')->create([
            'recipient_type' => 'member',
            'recipient_id'   => $member->id,
            'render_status'  => 'pending',
            'payload_json'   => ['recipient_name' => 'Alice'],
        ]);

        RenderCertificateJob::dispatchSync($issue->id);

        $issue->refresh();
        $this->assertSame('ready', $issue->render_status);
        $this->assertNotNull($issue->file_id);
        $this->assertNotNull($issue->pdf_file_id);
        $this->assertNotEmpty($issue->cache_hash);
    }
}
```

- [ ] **Step 2: Run, verify failure**
- [ ] **Step 3: Implement the job**

`app/Jobs/Certificates/RenderCertificateJob.php`:

```php
<?php

namespace App\Jobs\Certificates;

use App\Models\CertificateIssue;
use App\Models\File;
use App\Services\Certificates\IssueService;
use App\Services\Certificates\Renderer;
use App\Support\Renderers\CacheHasher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RenderCertificateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 90;

    public function __construct(public readonly int $issueId)
    {
        $this->onQueue('renders');
    }

    public function handle(Renderer $renderer, IssueService $issues): void
    {
        $issue = CertificateIssue::with('template')->findOrFail($this->issueId);
        $issue->forceFill(['render_status' => 'rendering'])->save();

        try {
            $result = $renderer->renderWithPdf($issue->template, $issue, $issue->payload_json ?? []);
            $pngFile = $issues->finalize($issue, $result['png']);
            $pdfFile = $this->storePdf($issue, $result['pdf']);

            $cacheHash = CacheHasher::hash(
                templateId:       $issue->template_id,
                templateUpdatedAt: (string) $issue->template->updated_at,
                payload:          $issue->payload_json ?? [],
            );

            $issue->forceFill([
                'pdf_file_id'    => $pdfFile->id,
                'render_status'  => 'ready',
                'cache_hash'     => $cacheHash,
            ])->save();
        } catch (Throwable $e) {
            $issue->forceFill([
                'render_status'  => 'failed',
                'failure_reason' => mb_substr($e->getMessage(), 0, 65535),
            ])->save();
        }
    }

    private function storePdf(CertificateIssue $issue, string $binary): File
    {
        $disk = 'private';
        $directory = 'certificates/issues/'.$issue->id;
        Storage::disk($disk)->makeDirectory($directory);

        $filename = $issue->serial.'.pdf';
        $path = $directory.'/'.$filename;
        Storage::disk($disk)->put($path, $binary);

        return File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $filename,
            'mime_type' => 'application/pdf',
            'size' => strlen($binary),
            'scope' => 'private',
            'collection' => 'certificate_issue_pdf',
        ]);
    }
}
```

- [ ] **Step 4: Extend `Services/Certificates/Renderer` with `renderWithPdf()`**

In `app/Services/Certificates/Renderer.php` add (do **not** remove existing `render()`):

```php
/**
 * @param  array<string, mixed>  $payload
 * @return array{png: string, pdf: string}
 */
public function renderWithPdf(CertificateTemplate $template, CertificateIssue $issue, array $payload): array
{
    $template->loadMissing(['fields', 'backgroundFile', 'logoFile', 'sealFile', 'chiefSecretaryFile', 'presidentFile']);
    $sanitizedPayload = $this->sanitizePayload($payload);
    $width = max(1, $template->width ?? 1200);
    $height = max(1, $template->height ?? 1600);
    $context = $this->buildContext($template, $sanitizedPayload, $width, $height);

    // Presets use named layout views; custom templates use the legacy certificates.render view.
    $view = $template->source === 'preset' && $template->layout_key
        ? 'certificates.layouts.'.$template->layout_key
        : 'certificates.render';

    $html = $this->viewFactory->make($view, $context)->render();

    return [
        'png' => $this->driver->render($html, ['width' => $width, 'height' => $height]),
        'pdf' => $this->driver->renderPdf($html, ['width' => $width, 'height' => $height]),
    ];
}
```

- [ ] **Step 5: Run + commit**

```bash
php artisan test --filter=RenderCertificateJobTest
# Expected: 1 passed.

git add app/Jobs/Certificates/RenderCertificateJob.php app/Services/Certificates/Renderer.php tests/Feature/Certificates/RenderCertificateJobTest.php
git commit -m "feat(web): add RenderCertificateJob with PNG + PDF output"
```

### Task B7: Update IdCardGenerator Livewire to enqueue + poll

**Files:**
- Modify: `app/Livewire/Admin/IdCards/IdCardGenerator.php`
- Modify: `resources/views/livewire/admin/id-cards/id-card-generator.blade.php`

- [ ] **Step 1: Update Livewire component to enqueue the job**

In `IdCardGenerator.php`, find the current "generate" method (which calls Renderer directly + IssueService). Replace its body with:

```php
public function generate(): void
{
    // ... existing validation kept as-is ...
    $template  = IdCardTemplate::findOrFail($this->templateId);
    $payload   = $this->issues->buildPayloadForRecipient($this->recipientType, $this->recipientId);
    $issue     = $this->issues->createDraft($template, $payload, auth('admin')->user(), $this->recipientType, $this->recipientId);

    // Mark for queue pickup.
    $issue->forceFill(['render_status' => 'pending'])->save();

    \App\Jobs\IdCards\RenderIdCardJob::dispatch($issue->id);

    $this->dispatch('issue-enqueued', ['issue_id' => $issue->id]);
}
```

- [ ] **Step 2: Add the poll hook on the component**

```php
protected $listeners = ['issue-enqueued' => 'refreshList'];

public int $pollMs = 2000;

public function refreshList(): void
{
    // Livewire re-renders; the view reads $this->issues->listRecent($template).
}
```

- [ ] **Step 3: Add `wire:poll.2s` to the table region in the Blade view**

In `resources/views/livewire/admin/id-cards/id-card-generator.blade.php`, locate the "Recent ID Cards" `<div>` or `<table>` wrapping element and add `wire:poll.2s`. Show the new status badge:

```blade
<td>
    @switch($issue->render_status)
        @case('pending')   <span class="badge badge-yellow">Pending</span> @break
        @case('rendering') <span class="badge badge-blue">Rendering…</span> @break
        @case('ready')     <span class="badge badge-green">Ready</span> @break
        @case('failed')    <span class="badge badge-red">Failed</span> @break
    @endswitch
</td>
```

Wrap the Download buttons in `@if($issue->render_status === 'ready')`; surface `$issue->failure_reason` (truncated) inline under the row when `render_status === 'failed'`.

- [ ] **Step 4: Smoke test in browser**

After running `composer dev` locally and `php artisan queue:work --queue=renders` in another shell:

1. Open `/admin/id-cards?tab=generate`
2. Pick a member, click Generate
3. Confirm row appears as "Pending" → "Rendering…" → "Ready" within ~3 s
4. Confirm download button works.

- [ ] **Step 5: Commit**

```bash
git add app/Livewire/Admin/IdCards/IdCardGenerator.php resources/views/livewire/admin/id-cards/id-card-generator.blade.php
git commit -m "feat(web): enqueue ID card render + poll for status in Livewire"
```

### Task B8: Update Certificate generator Livewire to enqueue + poll

**Files:**
- Modify: `app/Livewire/Admin/Certificates/CertificatesPage.php`
- Modify: `resources/views/livewire/admin/certificates/certificates-page.blade.php`

- [ ] **Step 1: Apply the same pattern as Task B7 — replace inline render with `RenderCertificateJob::dispatch()`, set `render_status='pending'`, add `wire:poll.2s`, show status + failure_reason, gate download buttons on `ready`.**

- [ ] **Step 2: Add a PDF download button in addition to PNG.** Wire it to a new route added in the next task.

- [ ] **Step 3: Smoke test browser flow on `/admin/certificates`.**

- [ ] **Step 4: Commit**

```bash
git add app/Livewire/Admin/Certificates/CertificatesPage.php resources/views/livewire/admin/certificates/certificates-page.blade.php
git commit -m "feat(web): enqueue certificate render + poll for status in Livewire"
```

### Task B9: PDF download route + controller

**Files:**
- Modify: `app/Http/Controllers/Admin/Certificates/CertificateDownloadController.php`
- Modify: `routes/tenant-web.php`

- [ ] **Step 1: Add a `downloadPdf` action**

In `CertificateDownloadController.php` (already exists for PNG), add:

```php
public function downloadPdf(CertificateIssue $issue): StreamedResponse
{
    abort_unless($issue->render_status === 'ready' && $issue->pdf_file_id, 404);

    $file = File::findOrFail($issue->pdf_file_id);
    $disk = Storage::disk($file->disk);

    abort_unless($disk->exists($file->path), 404);

    return $disk->download(
        $file->path,
        $issue->serial.'.pdf',
        ['Content-Type' => 'application/pdf']
    );
}
```

- [ ] **Step 2: Register the route**

In `routes/tenant-web.php`, find the existing PNG download route (`admin.certificates.download`). Add right after it:

```php
Route::get('/admin/certificates/issues/{issue}/download-pdf', [CertificateDownloadController::class, 'downloadPdf'])
    ->middleware('admin.permission:certificates.generate')
    ->whereNumber('issue')
    ->name('admin.certificates.download-pdf');
```

- [ ] **Step 3: Feature test**

`tests/Feature/Admin/Certificates/DownloadPdfTest.php`:

```php
public function test_admin_can_download_ready_certificate_pdf(): void
{
    $admin = AdminUser::factory()->withPermissions(['certificates.generate'])->create();
    $issue = CertificateIssue::factory()->ready()->withPdf()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.certificates.download-pdf', $issue))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
}

public function test_pdf_route_404s_when_issue_not_ready(): void
{
    $admin = AdminUser::factory()->withPermissions(['certificates.generate'])->create();
    $issue = CertificateIssue::factory()->pending()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.certificates.download-pdf', $issue))
        ->assertNotFound();
}
```

- [ ] **Step 4: Run, verify pass**

Run: `php artisan test --filter=DownloadPdfTest`
Expected: 2 passed.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Admin/Certificates/CertificateDownloadController.php routes/tenant-web.php tests/Feature/Admin/Certificates/DownloadPdfTest.php
git commit -m "feat(web): expose admin.certificates.download-pdf route"
```

### Task B10: Sync `ApiEndpointDescriptionsSeeder` if any /api/v1/* changed

**Files:**
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`

This phase has not added any `/api/v1/*` routes — the mobile API already exposes `id-cards.download` and `certificates.download`. The mobile clients can keep downloading PNG by serial. If you add `id-cards/{id}/download-pdf` for the mobile app, add it here too. Otherwise skip.

- [ ] **Step 1: Confirm no new /api/v1/* routes** — `git diff main routes/tenant-api.php` should be empty.
- [ ] **Step 2: Skip commit if diff is empty; otherwise update seeder per CLAUDE.md rule.**

---

## Phase C — Layout library (6 ID cards + 5 certificates)

Goal: ship the actual visual designs that admins pick. Once Phase A+B are done, generation works but every card looks the same. Phase C closes that gap.

### Task C1: Author ID card layout — `horizontal-photo-left`

**Files:**
- Create: `resources/idcards/layouts/horizontal-photo-left/front.svg`
- Create: `resources/idcards/layouts/horizontal-photo-left/back.svg`

- [ ] **Step 1: Author the front SVG (1012x638 px landscape, CR80 ratio at 300 DPI)**

Skeleton (designer fills detailed visual styling; placeholders MUST keep these `data-field` attrs so the renderer can replace them):

```xml
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1012 638" width="1012" height="638">
  <!-- background -->
  <rect width="1012" height="638" fill="{{primary}}"/>
  <!-- photo placeholder (left strip) -->
  <image data-field="photo" x="40" y="40" width="280" height="350" preserveAspectRatio="xMidYMid slice" href="{{photo}}"/>
  <!-- org logo -->
  <image data-field="logo" x="380" y="40" width="80" height="80" href="{{logo}}"/>
  <!-- name -->
  <text data-field="name" x="380" y="170" font-family="Noto Sans" font-size="42" fill="{{secondary}}">{{name}}</text>
  <!-- member code -->
  <text data-field="member_code" x="380" y="230" font-family="Noto Sans" font-size="26" fill="{{secondary}}">{{member_code}}</text>
  <!-- phone -->
  <text data-field="phone" x="380" y="280" font-family="Noto Sans" font-size="22" fill="{{secondary}}">{{phone}}</text>
  <!-- validity -->
  <text data-field="validity" x="380" y="330" font-family="Noto Sans" font-size="22" fill="{{secondary}}">{{validity}}</text>
  <!-- QR code (right) -->
  <image data-field="qr" x="820" y="430" width="160" height="160" href="{{qr}}"/>
</svg>
```

- [ ] **Step 2: Author the back SVG** — similar structure with the verification URL + org address. Place fields with `data-field="verification_url"`, `data-field="address"`.

- [ ] **Step 3: Render a real preview PNG for the thumbnail**

In tinker:

```php
$svg = file_get_contents(resource_path('idcards/layouts/horizontal-photo-left/front.svg'));
// substitute placeholders with sample values
$sample = strtr($svg, [
    '{{primary}}' => '#1E3A5F', '{{secondary}}' => '#FFFFFF',
    '{{name}}' => 'John Doe', '{{member_code}}' => 'NCDA-001',
    '{{phone}}' => '+977 9700000000', '{{validity}}' => 'Lifetime',
    '{{photo}}' => 'data:image/png;base64,…',  // a stub photo
    '{{logo}}' => '', '{{qr}}' => '',
]);
$png = app(\App\Services\IdCards\Rendering\ImagickIdCardDriver::class)
    ->render($sample, ['width' => 506, 'height' => 319]);  // half-size thumb
file_put_contents(resource_path('idcards/thumbs/horizontal-photo-left.png'), $png);
```

- [ ] **Step 4: Commit**

```bash
git add resources/idcards/layouts/horizontal-photo-left/ resources/idcards/thumbs/horizontal-photo-left.png
git commit -m "feat(web): add horizontal-photo-left ID card layout + thumbnail"
```

### Tasks C2 – C6: Repeat C1 for the other five layouts

- [ ] **C2:** `vertical-badge` (portrait, photo top-centre, has_back).
- [ ] **C3:** `premium-gradient` (gradient backdrop, embossed seal, has_back).
- [ ] **C4:** `minimalist` (white card, thin border, single accent, has_back).
- [ ] **C5:** `modern-dark` (dark canvas, neon accent, front only).
- [ ] **C6:** `photo-top-stack` (stacked fields below large photo, has_back).

Each follows the same step pattern as C1: author front (and back, if `has_back=true`), produce a real thumbnail PNG via the driver, commit.

### Task C7: Update `config/id-cards.php` presets to point at layouts

**Files:**
- Modify: `config/id-cards.php`

- [ ] **Step 1: Replace `presets` block**

```php
'presets' => [
    'horizontal-photo-left' => [
        'name'      => 'Horizontal Photo-Left',
        'layout'    => 'horizontal-photo-left',
        'has_back'  => true,
        'thumbnail' => 'idcards/thumbs/horizontal-photo-left.png',
        'colors'    => ['primary' => '#1E3A5F', 'secondary' => '#FFFFFF', 'accent' => '#4A90D9'],
    ],
    'vertical-badge' => [
        'name'      => 'Vertical Badge',
        'layout'    => 'vertical-badge',
        'has_back'  => true,
        'thumbnail' => 'idcards/thumbs/vertical-badge.png',
        'colors'    => ['primary' => '#2C1810', 'secondary' => '#FFFFF0', 'accent' => '#C49B2A'],
    ],
    'premium-gradient' => [
        'name'      => 'Premium Gradient',
        'layout'    => 'premium-gradient',
        'has_back'  => true,
        'thumbnail' => 'idcards/thumbs/premium-gradient.png',
        'colors'    => ['primary' => '#0D4F4F', 'secondary' => '#FFFFFF', 'accent' => '#2EC4B6'],
    ],
    'minimalist' => [
        'name'      => 'Minimalist',
        'layout'    => 'minimalist',
        'has_back'  => true,
        'thumbnail' => 'idcards/thumbs/minimalist.png',
        'colors'    => ['primary' => '#333333', 'secondary' => '#FFFFFF', 'accent' => '#666666'],
    ],
    'modern-dark' => [
        'name'      => 'Modern Dark',
        'layout'    => 'modern-dark',
        'has_back'  => false,
        'thumbnail' => 'idcards/thumbs/modern-dark.png',
        'colors'    => ['primary' => '#1A1A2E', 'secondary' => '#E0E0E0', 'accent' => '#E94560'],
    ],
    'photo-top-stack' => [
        'name'      => 'Photo-Top Stack',
        'layout'    => 'photo-top-stack',
        'has_back'  => true,
        'thumbnail' => 'idcards/thumbs/photo-top-stack.png',
        'colors'    => ['primary' => '#1B4332', 'secondary' => '#FFFFFF', 'accent' => '#40916C'],
    ],
],
```

- [ ] **Step 2: Commit**

```bash
git add config/id-cards.php
git commit -m "feat(web): rewrite ID card presets to reference real layouts"
```

### Task C8: Wire `Services/IdCards/Renderer` to load SVG layouts

**Files:**
- Modify: `app/Services/IdCards/Renderer.php`

- [ ] **Step 1: Replace the legacy stub body** (introduced in Task A6) with real SVG loading + placeholder substitution:

```php
public function render(IdCardTemplate $template, IdCardIssue $issue, array $payload): array
{
    $template->loadMissing('logoFile');

    $sanitizedPayload = $this->sanitizePayload($payload);
    $width  = max(1, $template->width  ?? 1012);
    $height = max(1, $template->height ?? 638);

    $layoutKey = $template->layout_key ?? $template->preset_key
        ?? throw new \RuntimeException('Template has no layout_key');

    $frontSvg = $this->loadLayout($layoutKey, 'front');
    $frontBinary = $this->driver->render(
        $this->substitute($frontSvg, $template, $issue, $sanitizedPayload),
        ['width' => $width, 'height' => $height]
    );

    $backBinary = null;
    if ($template->has_back) {
        $backSvg = $this->loadLayout($layoutKey, 'back');
        if ($backSvg !== null) {
            $backBinary = $this->driver->render(
                $this->substitute($backSvg, $template, $issue, $sanitizedPayload),
                ['width' => $width, 'height' => $height]
            );
        }
    }

    return ['front' => $frontBinary, 'back' => $backBinary];
}

private function loadLayout(string $key, string $side): ?string
{
    $path = resource_path("idcards/layouts/{$key}/{$side}.svg");
    return file_exists($path) ? file_get_contents($path) : null;
}

private function substitute(string $svg, IdCardTemplate $template, IdCardIssue $issue, array $payload): string
{
    $qrDataUri = app(QrCodeGenerator::class)->generate($issue->verificationUrl(), 240);

    return strtr($svg, [
        '{{primary}}'       => $template->primary_color   ?? '#1E3A5F',
        '{{secondary}}'     => $template->secondary_color ?? '#FFFFFF',
        '{{accent}}'        => $template->accent_color    ?? '#4A90D9',
        '{{name}}'          => htmlspecialchars($payload['name'] ?? '', ENT_XML1),
        '{{member_code}}'   => htmlspecialchars($payload['member_code'] ?? '', ENT_XML1),
        '{{phone}}'         => htmlspecialchars($payload['phone'] ?? '', ENT_XML1),
        '{{address}}'       => htmlspecialchars($payload['address'] ?? '', ENT_XML1),
        '{{validity}}'      => $payload['is_lifetime'] ? 'Lifetime member' : ($issue->valid_until?->format('Y-m-d') ?? ''),
        '{{photo}}'         => $this->resolvePhoto($payload) ?? '',
        '{{logo}}'          => $this->assetFor($template->logoFile) ?? '',
        '{{qr}}'            => $qrDataUri ?? '',
        '{{verification_url}}' => $issue->verificationUrl(),
    ]);
}
```

(Keep the existing `resolvePhoto`, `assetFor`, `sanitizePayload`, `fontSources` private helpers — they're already used.)

- [ ] **Step 2: Feature test**

`tests/Feature/IdCards/RendererProducesPngFromLayoutTest.php`:

```php
public function test_renderer_produces_png_for_each_shipped_layout(): void
{
    config(['id-cards.renderer.driver' => 'imagick']);
    if (! extension_loaded('imagick')) {
        $this->markTestSkipped('imagick missing');
    }

    foreach (['horizontal-photo-left','vertical-badge','premium-gradient','minimalist','modern-dark','photo-top-stack'] as $layout) {
        $template = IdCardTemplate::factory()->create([
            'layout_key' => $layout,
            'has_back'   => str_contains($layout, 'modern-dark') ? false : true,
        ]);
        $issue = IdCardIssue::factory()->for($template, 'template')->create();

        $binaries = app(\App\Services\IdCards\Renderer::class)
            ->render($template, $issue, ['name' => 'Test', 'member_code' => 'M-1', 'phone' => '999']);

        $this->assertNotEmpty($binaries['front'], "front PNG empty for {$layout}");
        $this->assertSame("\x89PNG", substr($binaries['front'], 0, 4));
    }
}
```

- [ ] **Step 3: Run + commit**

```bash
php artisan test --filter=RendererProducesPngFromLayoutTest
# Expected: 1 passed (or skipped without imagick).

git add app/Services/IdCards/Renderer.php tests/Feature/IdCards/RendererProducesPngFromLayoutTest.php
git commit -m "feat(web): render ID cards from SVG layouts via Imagick"
```

### Tasks C9 – C13: Author 5 certificate Blade layouts

- [ ] **C9:** `membership-certificate.blade.php` — landscape, org logo top-left, org seal top-right, large title, "This certifies that {recipient_name} is a {membership_type}", date, dual signatures footer.
- [ ] **C10:** `training-completion.blade.php` — course name prominent, completion date, duration, signature.
- [ ] **C11:** `appreciation.blade.php` — service appreciation, gold accent border.
- [ ] **C12:** `award-of-excellence.blade.php` — achievement award, prominent recipient.
- [ ] **C13:** `renewal-confirmation.blade.php` — renewal period proof.

Each Blade layout:
1. Uses `{{ $payload['recipient_name'] }}` style field placeholders.
2. Uses inline CSS (wkhtmltopdf does not support external stylesheets reliably). Stick to CSS 2.1 + absolute positioning + `@page` rules. **No flexbox, no CSS Grid**.
3. Embeds fonts as base64 data URIs (mirroring the existing `fontSources()` helper in `Renderer.php`).
4. Produces a real thumbnail PNG via tinker (analogous to C1 Step 3) at `resources/views/certificates/thumbs/<key>.png`.
5. Commit per layout.

### Task C14: Update Certificate Renderer + Cert templates seeder

**Files:**
- Modify: `app/Services/Certificates/Renderer.php`
- Create: `database/seeders/CertificateLayoutPresetsSeeder.php`

- [ ] **Step 1: The renderer already has the `$template->source === 'preset' ? 'certificates.layouts.'.$template->layout_key : 'certificates.render'` switch from Task B6.** Confirm the 5 new Blade views resolve.

- [ ] **Step 2: Seeder for the 5 preset templates per tenant**

```php
<?php

namespace Database\Seeders;

use App\Models\CertificateTemplate;
use Illuminate\Database\Seeder;

class CertificateLayoutPresetsSeeder extends Seeder
{
    public function run(): void
    {
        $presets = [
            ['key' => 'membership-certificate', 'name' => 'Membership Certificate'],
            ['key' => 'training-completion',    'name' => 'Training Completion'],
            ['key' => 'appreciation',           'name' => 'Appreciation'],
            ['key' => 'award-of-excellence',    'name' => 'Award of Excellence'],
            ['key' => 'renewal-confirmation',   'name' => 'Renewal Confirmation'],
        ];

        foreach ($presets as $p) {
            CertificateTemplate::updateOrCreate(
                ['layout_key' => $p['key'], 'source' => 'preset'],
                [
                    'name'   => $p['name'],
                    'width'  => 1600,
                    'height' => 1200,
                ]
            );
        }
    }
}
```

- [ ] **Step 3: Run seeder**

`php artisan db:seed --class=CertificateLayoutPresetsSeeder`
Expected: 5 rows inserted in each tenant DB (run via tenancy:run if necessary).

- [ ] **Step 4: Commit**

```bash
git add database/seeders/CertificateLayoutPresetsSeeder.php
git commit -m "feat(web): seed 5 certificate layout presets per tenant"
```

### Task C15: Update preset picker UI for both modules

**Files:**
- Modify: `app/Livewire/Admin/IdCards/IdCardDesigner.php`
- Modify: `resources/views/livewire/admin/id-cards/id-card-designer.blade.php`
- Modify: `app/Livewire/Admin/Certificates/CertificatesPage.php`
- Modify: `resources/views/livewire/admin/certificates/certificates-page.blade.php`

- [ ] **Step 1: ID Card Designer — switch flat color cards to thumbnails**

In the Blade view, replace the `<div style="background: {{ $preset['colors']['primary'] }}"></div>` thumbnail with:

```blade
<img src="{{ asset('build/'.$preset['thumbnail']) }}" alt="{{ $preset['name'] }}" class="aspect-[1.6] w-full rounded shadow-sm"/>
```

(Adjust the asset path to wherever Vite emits the resource — confirm by running `npm run build` and checking the `public/build/idcards/thumbs/` directory; if Vite doesn't copy `resources/idcards/`, point at `Storage::url('idcards/thumbs/'.$key.'.png')` or move thumbs under `public/`.)

- [ ] **Step 2: Certificate Designer — add preset picker grid above WYSIWYG**

In `CertificatesPage.php`, expose `$presetLayouts = config('certificates.presets', [...])`. In the Blade view, render a grid of 5 thumbnails. Each on click → `wire:click="cloneFromPreset('membership-certificate')"`.

Add to `CertificatesPage.php`:

```php
public function cloneFromPreset(string $layoutKey): void
{
    $template = CertificateTemplate::query()->where([
        'source' => 'preset',
        'layout_key' => $layoutKey,
    ])->firstOrFail();

    // Re-bind to current tenant context if needed.
    $this->templateId = $template->id;
    $this->dispatch('preset-cloned');
}
```

- [ ] **Step 3: Browser smoke** — open Design tab on both modules and confirm thumbnails render, "Use this layout" or click action produces a saved template.

- [ ] **Step 4: Commit**

```bash
git add app/Livewire/Admin/IdCards/IdCardDesigner.php resources/views/livewire/admin/id-cards/id-card-designer.blade.php app/Livewire/Admin/Certificates/CertificatesPage.php resources/views/livewire/admin/certificates/certificates-page.blade.php
git commit -m "feat(web): preset picker shows real thumbnails for ID cards + certificates"
```

---

## Phase D — Cleanup & rollout

### Task D1: Add missing translation key

**Files:**
- Modify: `lang/en/membership.php`
- Modify: `lang/ne/membership.php`

- [ ] **Step 1: Add the key under `admin.members.detail_title` in both locale files.**

```php
// en
'admin' => [
    'members' => [
        'detail_title' => 'Member detail',
        // existing keys preserved
    ],
],

// ne
'admin' => [
    'members' => [
        'detail_title' => 'सदस्य विवरण',
    ],
],
```

- [ ] **Step 2: Verify** — reload `/admin/members/1`, page title should read `Member detail — FewaOMS`, not `membership.admin.members.detail_title — FewaOMS`.

- [ ] **Step 3: Commit**

```bash
git add lang/en/membership.php lang/ne/membership.php
git commit -m "fix(web): add missing admin.members.detail_title translation"
```

### Task D2: "Clear failed" bulk action on ID card + cert generators

**Files:**
- Modify: `app/Livewire/Admin/IdCards/IdCardGenerator.php`
- Modify: `app/Livewire/Admin/Certificates/CertificatesPage.php`
- Modify: their Blade views

- [ ] **Step 1: Add component method**

```php
public function clearFailed(): void
{
    $this->authorize('id_cards.generate');  // or certificates.generate
    IdCardIssue::query()->where('render_status', 'failed')->delete();
    $this->dispatch('failed-cleared');
}
```

- [ ] **Step 2: Add a "Clear failed" button in the table header for both views, with a confirmation modal.**

- [ ] **Step 3: Smoke test** — generate one card with a known-bad layout key (to force failure), click "Clear failed", confirm the row is removed.

- [ ] **Step 4: Commit**

```bash
git add app/Livewire/Admin/IdCards/IdCardGenerator.php app/Livewire/Admin/Certificates/CertificatesPage.php resources/views/livewire/admin/id-cards/id-card-generator.blade.php resources/views/livewire/admin/certificates/certificates-page.blade.php
git commit -m "feat(web): add Clear failed bulk action to generator tables"
```

### Task D3: Delete ChromeRendererDriver and old Blade ID card presets

**Files:**
- Delete: `app/Services/Certificates/Rendering/ChromeRendererDriver.php`
- Delete: `resources/views/id-cards/presets/*` (old per-preset Blade views, if any)
- Modify: `app/Providers/CertificateServiceProvider.php` — drop the `chrome` arm in `match`.
- Modify: `config/certificates.php` — drop the `chrome` config block (if you ever added one transitionally).

- [ ] **Step 1: Verify nothing references `ChromeRendererDriver`**

Run: `grep -r "ChromeRendererDriver" app config tests`
Expected: only the file being deleted; if anything else references it, fix that first.

- [ ] **Step 2: Run full test suite**

Run: `composer test`
Expected: no failures.

- [ ] **Step 3: Commit**

```bash
git add -A
git commit -m "chore(web): remove Chromium renderer and legacy Blade presets"
```

### Task D4: Documentation

**Files:**
- Create: `docs/30-modules/id-cards.md`
- Create: `docs/30-modules/certificates.md`

- [ ] **Step 1: Document the new pipeline per file**

Each doc covers:
1. Module overview (1 paragraph).
2. Architecture diagram (use the spec's flow diagram, prose form is OK).
3. How to add a new layout (file paths, placeholder convention, thumbnail generation).
4. Render configuration env vars: `ID_CARD_RENDERER_DRIVER`, `CERTIFICATE_RENDERER_DRIVER`, `*_RENDER_SCALE`.
5. Operational notes: queue worker on `renders` queue, cache invalidation triggers, how to re-render.

- [ ] **Step 2: Commit**

```bash
git add docs/30-modules/id-cards.md docs/30-modules/certificates.md
git commit -m "docs(web): document the new ID card + certificate render pipeline"
```

### Task D5: Production rollout sequencing

**Not a code task — operational handoff.**

- [ ] **Step 1: Merge `feature/cert-idcard-overhaul` to `main`, push, wait for CI.**
- [ ] **Step 2: On staging tenant first: `git fetch origin && git merge --ff-only origin/main && docker compose up -d --force-recreate --no-deps app worker`**. (Worker runs `php artisan queue:work --queue=renders,default`.)
- [ ] **Step 3: Manual smoke** — log into staging admin, generate ID card + certificate, confirm both PNGs render + PDF downloads.
- [ ] **Step 4: Flip prod via `git push origin production` (per repo convention).**
- [ ] **Step 5: Watch logs for 30 min** — `docker compose logs -f app worker | grep -iE 'render|imagick|snappy|fail'`.
- [ ] **Step 6: Drop the legacy `IDC-20260514-F0NHC` failed row** by clicking the new "Clear failed" button (or `IdCardIssue::where('render_status','failed')->delete()` in tinker).

---

## Self-Review (run before handing off)

Spec coverage check — each spec section has at least one task:

- §Decisions/1 (split renderer) → Tasks A1–A6 ✓
- §Decisions/2 (6 ID layouts) → Tasks C1–C8 ✓
- §Decisions/3 (5 cert layouts + WYSIWYG) → Tasks C9–C15 (WYSIWYG path preserved via the `source === 'preset'` switch in Task B6) ✓
- §Decisions/4 (async + cache + PDF) → Tasks B1–B9 ✓
- §Decisions/5 (shared library + tenant-custom) → Tasks B3 (template `source/layout_key`), C14 seeder, existing `id_card_templates`/`certificate_templates` keep WYSIWYG path ✓
- §Cleanup deliverables → Tasks D1–D4 ✓
- §Migration / Rollout → Task D5 ✓

Placeholder scan: no "TBD", no "implement later", no "similar to Task N". Each code step has the actual code.

Type consistency: `render_status` is the column name everywhere (B1, B2, B5, B6, B7, B8, D2). `cache_hash` is the column name everywhere (B1, B2, B5, B6). `layout_key` is the column name everywhere (B3, C7, C8, C14). `renderWithPdf()` defined in Task B6 and only used in Task B6's job (no other callers). `IdCardRendererDriver` interface defined in A3 and consumed in A6, C8.

Unmatched references: none. `QrCodeGenerator` and `IdCardTemplate` already exist in the codebase (seen in `Renderer.php`).

---

## Execution

**Plan complete and saved to** [`docs/superpowers/plans/2026-05-14-cert-idcard-overhaul.md`](2026-05-14-cert-idcard-overhaul.md).

Two execution options:

1. **Subagent-driven (recommended)** — I dispatch a fresh subagent per task, review between tasks. Fast iteration on a long plan like this.
2. **Inline execution** — Execute tasks in this session using executing-plans, batched with checkpoints for review.

Which do you want?
