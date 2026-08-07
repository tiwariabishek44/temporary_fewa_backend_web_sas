<?php

namespace Tests\Unit\Services\IdCards;

use App\Services\IdCards\TextFitter;
use Tests\TestCase;

/**
 * The org name on an ID card is a free-text tenant setting (`org.name_en`,
 * varchar 255). Before TextFitter, the layouts drew it at a hard-coded font-size,
 * so a long name ran off the edge of the card and was clipped by the card's
 * rounded clip-path — on a PHYSICAL, printed membership card.
 *
 * These tests pin the two properties that make that impossible to regress:
 *
 *   1. A name that ALREADY fits is left at the design's size (so every existing
 *      short-named tenant's card renders exactly as before — this fix is not
 *      allowed to restyle cards that were never broken).
 *   2. A name that does NOT fit comes back at a size that DOES, monotonically:
 *      longer name => smaller (or equal) size, and never larger than `base`.
 *
 * The measured widths here are the same imagettfbbox() numbers the renderer uses,
 * calibrated against a real librsvg raster of the shipped layouts (librsvg is the
 * engine Imagick uses in production).
 */
class TextFitterTest extends TestCase
{
    private const LATIN = [
        'base' => 30,
        'max_width' => 534,
        'letter_spacing' => 1.5,
        'uppercase' => true,
        'font' => 'NotoSans-SemiBold.ttf',
    ];

    private const DEVANAGARI = [
        'base' => 30,
        'max_width' => 464,
        'font' => 'NotoSansDevanagari-Bold.ttf',
    ];

    private function fitter(): TextFitter
    {
        return new TextFitter;
    }

    public function test_a_name_that_fits_keeps_the_designs_base_size(): void
    {
        // Short tenant name — this is the "don't touch cards that were fine" case.
        $this->assertSame(30.0, $this->fitter()->fit('Rolpali Sewa Samaj', self::LATIN));
        $this->assertSame(30.0, $this->fitter()->fit('रोल्पाली सेवा समाज', self::DEVANAGARI));
    }

    public function test_an_empty_name_keeps_the_base_size(): void
    {
        $this->assertSame(30.0, $this->fitter()->fit('', self::LATIN));
        $this->assertSame(30.0, $this->fitter()->fit('   ', self::LATIN));
    }

    public function test_a_long_name_is_shrunk_below_the_base_size(): void
    {
        $size = $this->fitter()->fit(
            'Federation of Nepalese Chambers of Commerce and Industry',
            self::LATIN
        );

        $this->assertLessThan(30.0, $size);
        $this->assertGreaterThan(0.0, $size);
    }

    /**
     * NCDA's real Nepali name — the tenant that reported this bug.
     */
    public function test_ncdas_devanagari_name_is_shrunk_to_fit(): void
    {
        $size = $this->fitter()->fit('नेपाल केमिष्ट एण्ड ड्रगिष्ट एसोसिएसन', self::DEVANAGARI);

        $this->assertLessThan(30.0, $size);
        $this->assertGreaterThan(20.0, $size, 'a 36-char name should barely shrink, not collapse');
    }

    /**
     * The core guarantee, asserted the same way the renderer computes it: the
     * returned size must make the measured advance width FIT the box.
     *
     * Devanagari is measured without shaping (GD has no HarfBuzz), which
     * OVER-estimates — shaping only merges conjuncts and zeroes combining marks,
     * so real rendered width is always <= this. Asserting the over-estimate fits
     * is therefore strictly stronger than asserting the real render fits.
     *
     * @dataProvider overflowingNameProvider
     */
    public function test_the_returned_size_actually_fits_the_box(string $text, array $spec): void
    {
        $size = $this->fitter()->fit($text, $spec);

        $box = imagettfbbox(
            $size * 0.75,   // GD takes points; SVG font-size is px
            0,
            resource_path('fonts/'.$spec['font']),
            ($spec['uppercase'] ?? false) ? mb_strtoupper($text) : $text
        );

        $width = max($box[2], $box[4]) - min($box[0], $box[6]);
        $width += ($spec['letter_spacing'] ?? 0) * (mb_strlen($text) - 1);

        $this->assertLessThanOrEqual(
            $spec['max_width'],
            $width,
            sprintf(
                'fit() returned %s, at which "%s" is %.1f units wide — wider than its %s-unit box. '.
                'This is the clipped-org-name bug: the size returned must always FIT.',
                $size, mb_substr($text, 0, 40).'…', $width, $spec['max_width']
            )
        );
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function overflowingNameProvider(): array
    {
        return [
            'latin, long' => [
                'Federation of Nepalese Chambers of Commerce and Industry',
                self::LATIN,
            ],
            // The regression that killed the original `min` floor: floored at 12,
            // this rendered 787 units wide on a 638-unit card.
            'latin, absurd' => [
                'National Federation of Nepalese Chambers of Commerce Industry and Allied Professional Trade Associations',
                self::LATIN,
            ],
            'devanagari, ncda' => [
                'नेपाल केमिष्ट एण्ड ड्रगिष्ट एसोसिएसन',
                self::DEVANAGARI,
            ],
            'devanagari, long' => [
                'अखिल नेपाल राष्ट्रिय स्वतन्त्र विद्यार्थी युनियन क्रान्तिकारी',
                self::DEVANAGARI,
            ],
            'devanagari, absurd' => [
                'अखिल नेपाल राष्ट्रिय स्वतन्त्र विद्यार्थी युनियन क्रान्तिकारी संगठन केन्द्रीय समिति',
                self::DEVANAGARI,
            ],
        ];
    }

    /**
     * A newline in the org name must not defeat the fitter.
     *
     * imagettfbbox() treats "\n" as a HARD LINE BREAK and measures only the widest
     * line; librsvg (production) collapses the newline to a space and lays the whole
     * string on ONE line. If the fitter measured the raw string it would size to the
     * widest line and then overflow when librsvg renders the full run — the exact
     * clip-on-plastic bug this task removes, sneaking back through a measure/render
     * disagreement. TextFitter collapses whitespace before measuring, so the size it
     * returns must fit the WHOLE one-line string (which is what librsvg draws).
     *
     * Reachability is real: org.name_en/_ne are validated `string|max:120`, and
     * Laravel's `string` rule does not reject "\n"; values also arrive via seeder /
     * import / tinker.
     */
    public function test_a_newline_in_the_name_does_not_defeat_the_fitter(): void
    {
        // The reviewer's proof-of-bug input. Widest LINE is short; the full ONE-LINE
        // string is long and must drive the size.
        $text = "NEPAL CHEMIST\nAND DRUGGIST ASSOCIATION FEDERATION";

        $size = $this->fitter()->fit($text, self::LATIN);

        // Measure the way librsvg lays it out: whitespace collapsed to one line.
        $oneLine = trim((string) preg_replace('/\s+/u', ' ', $text));
        $box = imagettfbbox(
            $size * 0.75,
            0,
            resource_path('fonts/'.self::LATIN['font']),
            mb_strtoupper($oneLine)
        );
        $width = max($box[2], $box[4]) - min($box[0], $box[6]);
        $width += self::LATIN['letter_spacing'] * (mb_strlen($oneLine) - 1);

        $this->assertLessThanOrEqual(
            self::LATIN['max_width'],
            $width,
            sprintf(
                'fit() returned %s for a name with an embedded newline, but librsvg lays the whole '.
                'string on one line at %.1f units — wider than the %s-unit box. The newline was '.
                'measured as a line break (widest line only) instead of being collapsed.',
                $size, $width, self::LATIN['max_width']
            )
        );

        // And it genuinely had to shrink — the one-line form overflows at base 30.
        $this->assertLessThan(30.0, $size);
    }

    /**
     * There is no configurable floor, precisely so that a floor can never BIND and
     * re-introduce the overflow. A longer name must never come back LARGER.
     */
    public function test_size_is_monotonically_non_increasing_in_name_length(): void
    {
        $previous = PHP_FLOAT_MAX;

        foreach (['Alpha Co', 'Alpha Beta Trading Co', 'Alpha Beta Gamma Delta Trading Company',
            'Alpha Beta Gamma Delta Epsilon Zeta Eta Theta Trading Company Limited'] as $name) {
            $size = $this->fitter()->fit($name, self::LATIN);

            $this->assertLessThanOrEqual($previous, $size, "size grew for the longer name: {$name}");
            $this->assertLessThanOrEqual(30.0, $size, 'size must never exceed the design base');

            $previous = $size;
        }
    }

    /**
     * A spec whose font file does not exist must still degrade to a size that fits
     * (generous per-character fallback), never to the un-shrunk base — otherwise a
     * missing font would silently restore the clipping bug.
     */
    public function test_a_missing_font_still_shrinks_a_long_name(): void
    {
        $size = $this->fitter()->fit(
            'Federation of Nepalese Chambers of Commerce and Industry',
            ['base' => 30, 'max_width' => 534, 'font' => 'DoesNotExist.ttf']
        );

        $this->assertLessThan(30.0, $size);
    }
}
