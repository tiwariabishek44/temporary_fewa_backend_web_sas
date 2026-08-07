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
