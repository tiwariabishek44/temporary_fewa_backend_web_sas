<?php

namespace App\Services\IdCards;

use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Throwable;

class QrCodeGenerator
{
    /**
     * Generate a QR code data URI for inline use. Prefers PNG (requires the
     * imagick PHP extension) and falls back to SVG when PNG rendering is
     * unavailable, so callers never crash a request because of a missing
     * runtime dependency.
     */
    public function generate(string $url, int $size = 150): string
    {
        try {
            $png = QrCode::format('png')
                ->size($size)
                ->margin(1)
                ->generate($url);

            return 'data:image/png;base64,'.base64_encode($png);
        } catch (Throwable) {
            return $this->generateSvgDataUri($url, $size);
        }
    }

    /**
     * Generate the QR code as raw bytes plus the associated mime type, again
     * preferring PNG and falling back to SVG. Suitable for download streams.
     *
     * @return array{bytes: string, mime: string, extension: string}
     */
    public function generateBinary(string $url, int $size = 600): array
    {
        try {
            $png = QrCode::format('png')
                ->size($size)
                ->margin(1)
                ->generate($url);

            return ['bytes' => (string) $png, 'mime' => 'image/png', 'extension' => 'png'];
        } catch (Throwable) {
            $svg = (string) QrCode::format('svg')
                ->size($size)
                ->margin(1)
                ->generate($url);

            return ['bytes' => $svg, 'mime' => 'image/svg+xml', 'extension' => 'svg'];
        }
    }

    private function generateSvgDataUri(string $url, int $size): string
    {
        $svg = (string) QrCode::format('svg')
            ->size($size)
            ->margin(1)
            ->generate($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
