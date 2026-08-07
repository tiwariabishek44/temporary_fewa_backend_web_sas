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

        $image = new Imagick();
        try {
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

            return $image->getImageBlob();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Failed to render ID card via Imagick: '.$e->getMessage(),
                previous: $e
            );
        } finally {
            $image->clear();
        }
    }
}
