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

        $image = new \Imagick;
        $image->readImageBlob($binary);
        $this->assertSame(400, $image->getImageWidth());  // 200 * scale 2
        $this->assertSame(200, $image->getImageHeight());
    }
}
