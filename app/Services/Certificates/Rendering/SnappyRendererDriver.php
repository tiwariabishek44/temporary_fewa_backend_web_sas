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
        $this->assertBinaryAvailable();

        $width = max(1, (int) ($options['width'] ?? 1200));
        $height = max(1, (int) ($options['height'] ?? 1600));

        $pdfBinary = $this->renderPdf($html, $options);

        $image = new Imagick();
        try {
            $image->setResolution(150 * $this->deviceScaleFactor, 150 * $this->deviceScaleFactor);
            $image->readImageBlob($pdfBinary);
            $image->setIteratorIndex(0);
            $image->setImageFormat('png');
            $image->setImageBackgroundColor('white');
            $image = $image->flattenImages();
            $image->resizeImage(
                $width * $this->deviceScaleFactor,
                $height * $this->deviceScaleFactor,
                Imagick::FILTER_LANCZOS,
                1.0
            );

            return $image->getImageBlob();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Failed to rasterise PDF to PNG: '.$e->getMessage(),
                previous: $e
            );
        } finally {
            $image->clear();
        }
    }

    public function renderPdf(string $html, array $options = []): string
    {
        $this->assertBinaryAvailable();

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

    /**
     * T7-008: explicit precheck for the wkhtmltopdf binary.
     *
     * Without this, missing-binary failures bubble up as opaque proc_open
     * errors from barryvdh/laravel-snappy — confusing in local dev where
     * developers may not have wkhtmltopdf installed on the host (the binary
     * lives inside the Docker app container).
     */
    private function assertBinaryAvailable(): void
    {
        $binary = (string) config('snappy.pdf.binary');

        if ($binary === '' || ! is_executable($binary)) {
            throw new RuntimeException(
                "wkhtmltopdf binary not found or not executable at {$binary}. "
                ."In local dev, run certificate/ID-card rendering inside the app container "
                ."(e.g. `docker compose exec app php artisan queue:work --queue=renders`) "
                ."or install wkhtmltopdf on the host and update WKHTMLTOPDF_BINARY in .env."
            );
        }
    }
}
