<?php

namespace Tests\Unit\Services\IdCards;

use App\Services\IdCards\Rendering\FakeIdCardDriver;
use Tests\TestCase;

class FakeIdCardDriverTest extends TestCase
{
    public function test_fake_driver_returns_non_empty_png_binary(): void
    {
        $driver = new FakeIdCardDriver;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="#000"/></svg>';

        $binary = $driver->render($svg, ['width' => 100, 'height' => 100]);

        $this->assertNotEmpty($binary);
        $this->assertSame("\x89PNG", substr($binary, 0, 4));
    }
}
