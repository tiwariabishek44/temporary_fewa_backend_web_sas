<?php

namespace Tests\Unit\Theme;

use App\Support\Theme\ColorPalette;
use Tests\TestCase;

class ColorPaletteSanitizeTest extends TestCase
{
    public function test_is_valid_hex_accepts_3_and_6_digit_only(): void
    {
        $this->assertTrue(ColorPalette::isValidHex('#FFF'));
        $this->assertTrue(ColorPalette::isValidHex('#1d4ed8'));
        $this->assertFalse(ColorPalette::isValidHex('1D4ED8'));   // no hash
        $this->assertFalse(ColorPalette::isValidHex('#12'));      // wrong length
        $this->assertFalse(ColorPalette::isValidHex('#GGGGGG'));  // non-hex
        $this->assertFalse(ColorPalette::isValidHex(123));        // non-string
        $this->assertFalse(ColorPalette::isValidHex(null));
    }

    public function test_sanitize_keeps_valid_editable_tokens(): void
    {
        $out = ColorPalette::sanitize(['primary' => '#1D4ED8', 'surface' => '#fff']);
        $this->assertSame(['primary' => '#1D4ED8', 'surface' => '#fff'], $out);
    }

    public function test_sanitize_drops_status_and_unknown_tokens(): void
    {
        $out = ColorPalette::sanitize(['primary' => '#1D4ED8', 'success' => '#000000', 'bogus' => '#111111']);
        $this->assertSame(['primary' => '#1D4ED8'], $out);
    }

    public function test_sanitize_drops_invalid_hex_values(): void
    {
        $out = ColorPalette::sanitize(['primary' => 'red', 'secondary' => '#12', 'accent' => 123, 'text' => '#1D4ED8']);
        $this->assertSame(['text' => '#1D4ED8'], $out);
    }

    public function test_sanitize_output_follows_editable_tokens_order_regardless_of_input_order(): void
    {
        $out = ColorPalette::sanitize(['surface' => '#ffffff', 'primary' => '#1D4ED8']);
        $this->assertSame(['primary' => '#1D4ED8', 'surface' => '#ffffff'], $out);
        $this->assertSame(['primary', 'surface'], array_keys($out));
    }

    public function test_is_valid_hex_rejects_4_and_8_digit(): void
    {
        $this->assertFalse(ColorPalette::isValidHex('#FFFF'));
        $this->assertFalse(ColorPalette::isValidHex('#FFFFFFFF'));
    }
}
