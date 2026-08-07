<?php

namespace App\Services\IdCards;

/**
 * Deterministic shrink-to-fit sizing for ID-card header text (org name, tagline).
 *
 * WHY THIS EXISTS
 * ───────────────
 * The header text nodes in the layout SVGs carried a HARD-CODED font-size, sized
 * against whatever demo name the design was drawn with. `org.name_en` /
 * `org.name_ne` are free-text tenant settings (varchar 255), so a longer org name
 * simply ran past the edge of the card and got clipped by the card's rounded
 * clip-path — on a PHYSICAL, printed membership card. This class computes a
 * font-size that makes the name fit its box, so the card degrades by getting
 * SMALLER rather than by getting CUT OFF.
 *
 * WHY IT IS DONE IN PHP AND NOT IN THE SVG
 * ────────────────────────────────────────
 * Cards rasterise through Imagick → librsvg. librsvg has no JS, and its support
 * for `textLength`/`lengthAdjust` (the declarative SVG way to squeeze text into a
 * box) is unreliable — and even where honoured it DISTORTS glyphs rather than
 * reducing the type size, which looks especially bad in Devanagari. So the size is
 * resolved server-side into a plain `font-size="21.4"` attribute, which every
 * renderer in the pipeline (librsvg for print, the browser for the inline
 * previews) understands identically.
 *
 * HOW THE MEASUREMENT WORKS — AND WHY IT IS SAFE
 * ─────────────────────────────────────────────
 * Widths come from `imagettfbbox()` against the very TTFs this repo ships in
 * resources/fonts (the same files the Dockerfile installs into the image's
 * fontconfig, so print and measurement agree on the face). Two calibration facts,
 * both verified against a real librsvg render of the shipped layouts:
 *
 *  1. GD's size argument is in POINTS while SVG `font-size` is in px/user-units,
 *     hence PT_PER_PX. With that conversion, LATIN measurement lands within 1% of
 *     librsvg (measured: 366.8 vs 364.4 px, 977.5 vs 974.6 px).
 *
 *  2. GD/FreeType does NOT do complex-script shaping (no HarfBuzz), so DEVANAGARI
 *     measures ~13-17% WIDER than librsvg actually renders it. That error is in
 *     the SAFE direction and is not a coincidence: shaping only ever MERGES
 *     consonants into conjunct ligatures and turns matras/marks into zero-advance
 *     glyphs, and re-ordering a pre-base matra does not change the total advance.
 *     Shaped width is therefore always <= the unshaped advance sum, making our
 *     measurement a provable UPPER BOUND on the rendered width. A name can only
 *     ever come out slightly smaller than strictly necessary — never clipped.
 *     This is why no fudge factor is applied: a "correction" that assumed a
 *     typical conjunct density would UNDER-estimate a conjunct-free name and put
 *     the overflow bug straight back.
 *
 * Uppercase specs are measured in their uppercased form because the browser
 * previews apply `text-transform:uppercase` (librsvg ignores it), and the size
 * must fit the WIDER of the two renderings.
 */
class TextFitter
{
    /**
     * imagettfbbox() takes a POINT size; SVG font-size is in px (user units).
     * px -> pt is 72/96.
     */
    private const PT_PER_PX = 0.75;

    /**
     * Fallback advance estimate (em per character) used only when GD/FreeType or
     * the font file is unavailable. Deliberately generous — both the Latin
     * (~0.59 em) and Devanagari (~0.45 em) faces we ship measure well below it, so
     * the fallback over-shrinks rather than overflowing.
     */
    private const FALLBACK_EM_PER_CHAR = 0.68;

    /**
     * Degeneracy guard, NOT a readability floor.
     *
     * There is deliberately no configurable minimum size. A floor that can BIND is
     * a floor that can clip: clamping the size means the text is once again wider
     * than its box, which is the exact bug this class exists to remove. (Measured:
     * a 105-character org name against a min of 12 rendered 787 units wide on a
     * 638-unit card — straight off the edge.) The size is therefore always the one
     * that actually fits, and a pathologically long name simply renders small —
     * which is what the fix was asked for ("make smaller if needed") and is
     * strictly better than a name that is cut in half on a printed card. This
     * constant only stops a degenerate/zero size for absurd input.
     */
    private const HARD_FLOOR = 6.0;

    /**
     * Resolve the font-size (in SVG user units) at which $text fits $spec's box.
     *
     * Returns $spec['base'] untouched when the text already fits, so every card
     * whose org name fits today renders byte-identically to before.
     *
     * @param  array{base?: float|int, max_width?: float|int, letter_spacing?: float|int, uppercase?: bool, font?: string}  $spec
     */
    public function fit(string $text, array $spec): float
    {
        $base = (float) ($spec['base'] ?? 16);
        $maxWidth = (float) ($spec['max_width'] ?? 0);
        $letterSpacing = (float) ($spec['letter_spacing'] ?? 0);

        // Collapse ALL whitespace runs (including newlines/tabs) to a single space,
        // then trim. This is load-bearing, not cosmetic: imagettfbbox() treats "\n"
        // as a HARD LINE BREAK and returns the bbox of only the WIDEST line, whereas
        // librsvg (the production rasteriser) collapses the newline to a space and
        // lays the whole string out on ONE line. Measuring the raw string would
        // therefore UNDER-estimate the rendered width and clip a multi-word name
        // that happens to contain a newline — org.name_en/_ne are free text
        // (validated 'string|max:120', which does NOT reject "\n") and also arrive
        // via seeder/import/tinker. Renderer::substitute() normalises the same
        // fields the same way, so measurement and render see the identical string.
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text === '' || $maxWidth <= 0 || $base <= 0) {
            return $base;
        }

        if ($spec['uppercase'] ?? false) {
            $text = mb_strtoupper($text);
        }

        $chars = mb_strlen($text);

        // SVG letter-spacing is an absolute length: it does NOT scale with
        // font-size. So it is a constant addend, not part of the linear term.
        $spacing = $letterSpacing * max(0, $chars - 1);

        $glyphs = $this->glyphWidth($text, $base, $spec['font'] ?? null);

        if ($glyphs <= 0.0) {
            return $base;
        }

        if ($glyphs + $spacing <= $maxWidth) {
            return $base;   // already fits — leave the design's size alone
        }

        // width(size) = glyphs * (size / base) + spacing  =>  solve for width == maxWidth.
        // Note `spacing` is NOT part of the linear term: SVG letter-spacing is an
        // absolute length, so it stays constant as the font-size shrinks. Verified
        // against librsvg (a 30px title measured 974.6 and the same string at 15px
        // measured 528.6 — i.e. the glyph run halved while the 81 units of
        // letter-spacing did not).
        $available = $maxWidth - $spacing;

        if ($available <= 0.0) {
            return self::HARD_FLOOR;   // letter-spacing alone overflows; nothing to solve
        }

        $fitted = $base * ($available / $glyphs);

        // Round DOWN to 0.1 so rounding can never re-introduce the overflow.
        $fitted = floor($fitted * 10) / 10;

        return max(self::HARD_FLOOR, min($base, $fitted));
    }

    /**
     * Advance width of $text at $pxSize, EXCLUDING letter-spacing.
     */
    private function glyphWidth(string $text, float $pxSize, ?string $font): float
    {
        $path = $font ? resource_path('fonts/'.$font) : null;

        if ($path !== null && function_exists('imagettfbbox') && is_file($path)) {
            $box = @imagettfbbox($pxSize * self::PT_PER_PX, 0, $path, $text);

            if (is_array($box)) {
                $width = max($box[2], $box[4]) - min($box[0], $box[6]);

                if ($width > 0) {
                    return (float) $width;
                }
            }
        }

        // GD/FreeType or the font file is unavailable — degrade to a generous
        // per-character estimate rather than letting the text overflow.
        return mb_strlen($text) * self::FALLBACK_EM_PER_CHAR * $pxSize;
    }
}
