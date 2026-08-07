<?php

namespace Tests\Feature\Certificates;

use App\Services\Certificates\Rendering\SnappyRendererDriver;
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
