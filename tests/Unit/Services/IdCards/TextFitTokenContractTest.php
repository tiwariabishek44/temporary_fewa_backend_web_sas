<?php

namespace Tests\Unit\Services\IdCards;

use Tests\TestCase;

/**
 * Contract between the layout SVGs and `id-cards.presets.<key>.text_fit`.
 *
 * The shrink-to-fit sizes reach the SVG as {{org_name_size}}-style tokens that
 * Renderer::textFitTokens() builds from the preset's `text_fit` block. The failure
 * mode this test exists to prevent is SILENT and ugly:
 *
 *   Renderer::stripUnresolvedTokens() deletes any {{token}} that nothing resolved,
 *   so a layout that asks for `font-size="{{org_name_size}}"` while its preset has
 *   no matching `text_fit` entry does not error — it emits `font-size=""` and the
 *   header text quietly falls back to the renderer's default size. A typo in either
 *   file, or copying a text_fit layout to a new preset and forgetting the config,
 *   lands exactly there.
 *
 * So: every *_size token drawn by a layout must have a spec, and (the other
 * direction) every spec must name a real font file, since a spec pointing at a
 * missing TTF silently degrades to the coarse fallback estimate.
 */
class TextFitTokenContractTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function layoutSideProvider(): array
    {
        $root = dirname(__DIR__, 4);
        $presets = (require $root.'/config/id-cards.php')['presets'] ?? [];

        $cases = [];

        foreach (array_keys($presets) as $key) {
            foreach (['front', 'back'] as $side) {
                if (file_exists($root."/resources/idcards/layouts/{$key}/{$side}.svg")) {
                    $cases["{$key}/{$side}"] = [$key, $side];
                }
            }
        }

        return $cases;
    }

    /**
     * @dataProvider layoutSideProvider
     */
    public function test_every_size_token_a_layout_draws_has_a_text_fit_spec(string $key, string $side): void
    {
        $svg = (string) file_get_contents(resource_path("idcards/layouts/{$key}/{$side}.svg"));

        // Comments explain the removed emblem plate etc. — only look at drawn markup.
        $drawn = preg_replace('/<!--.*?-->/s', '', $svg) ?? $svg;

        preg_match_all('/\{\{([a-zA-Z0-9_]+)_size\}\}/', $drawn, $matches);

        $tokens = array_unique($matches[1] ?? []);

        if ($tokens === []) {
            $this->assertTrue(true, "{$key}/{$side} uses no shrink-to-fit tokens");

            return;
        }

        $specs = config("id-cards.presets.{$key}.text_fit", []);

        foreach ($tokens as $field) {
            $this->assertArrayHasKey(
                $field,
                $specs,
                "{$key}/{$side}.svg draws font-size=\"{{{$field}_size}}\" but preset '{$key}' declares no ".
                "text_fit['{$field}'] spec. stripUnresolvedTokens() will silently blank it to ".
                'font-size="" and the header will render at the renderer default.'
            );
        }
    }

    /**
     * @dataProvider layoutSideProvider
     */
    public function test_every_text_fit_spec_names_a_font_that_exists(string $key, string $side): void
    {
        $specs = config("id-cards.presets.{$key}.text_fit", []);

        if ($specs === []) {
            $this->assertTrue(true, "preset {$key} declares no text_fit");

            return;
        }

        foreach ($specs as $field => $spec) {
            $this->assertArrayHasKey('font', $spec, "{$key}.text_fit.{$field} names no font");

            $this->assertFileExists(
                resource_path('fonts/'.$spec['font']),
                "{$key}.text_fit.{$field} points at resources/fonts/{$spec['font']}, which does not exist. ".
                'TextFitter would fall back to a coarse per-character estimate and over-shrink the name.'
            );

            $this->assertArrayHasKey('base', $spec, "{$key}.text_fit.{$field} declares no base size");
            $this->assertArrayHasKey('max_width', $spec, "{$key}.text_fit.{$field} declares no max_width");
        }
    }

    /**
     * Guards the font-weight coupling trap.
     *
     * The header text nodes request font-weight 800 / bold(700), but the text_fit
     * specs MEASURE with NotoSans-SemiBold.ttf (600). That is only correct because
     * resources/fonts ships no heavier Latin Noto face: fontconfig, asked for 700/800
     * with nothing above 600 present, serves SemiBold — the exact face the fitter
     * measured, which is why the librsvg calibration landed within 1%.
     *
     * The trap: Dockerfile:~103 installs the fonts with a glob (`COPY
     * resources/fonts/*.ttf`). The day anyone drops a NotoSans-Bold.ttf in for an
     * unrelated reason, fontconfig starts serving that WIDER face for the 700/800
     * request while TextFitter keeps measuring SemiBold — and long names silently
     * begin clipping again, invisibly, on printed cards. This test makes that change
     * fail LOUDLY here instead: SemiBold must remain the heaviest Latin Noto face
     * shipped, or the text_fit `font` must be updated to whatever is now heaviest.
     */
    public function test_semibold_is_the_heaviest_latin_noto_face_shipped(): void
    {
        // Weight rank of the Latin Noto Sans faces we might ship, heaviest last.
        $weightRank = [
            'Thin' => 100, 'ExtraLight' => 200, 'Light' => 300, 'Regular' => 400,
            'Medium' => 500, 'SemiBold' => 600, 'Bold' => 700, 'ExtraBold' => 800, 'Black' => 900,
        ];

        $faces = glob(resource_path('fonts/NotoSans-*.ttf')) ?: [];

        $heaviest = 0;
        $heaviestName = 'SemiBold';
        foreach ($faces as $path) {
            // NotoSans-<Weight>.ttf  (Devanagari faces are NotoSansDevanagari-*, excluded by the glob)
            if (! preg_match('/NotoSans-([A-Za-z]+)\.ttf$/', $path, $m)) {
                continue;
            }
            $rank = $weightRank[$m[1]] ?? 0;
            if ($rank > $heaviest) {
                $heaviest = $rank;
                $heaviestName = $m[1];
            }
        }

        $this->assertSame(
            'SemiBold',
            $heaviestName,
            "The heaviest Latin Noto Sans face shipped is now '{$heaviestName}', not SemiBold. ".
            'The header SVGs request weight 700/800, so fontconfig will render that heavier face while '.
            'the text_fit specs still MEASURE with NotoSans-SemiBold.ttf — long org names will clip. '.
            "Update presets.*.text_fit['org_name'*].font to 'NotoSans-{$heaviestName}.ttf' (and re-check ".
            'the librsvg calibration), or remove the heavier face.'
        );
    }

    /**
     * The Devanagari side is coupled correctly and this pins it: the v2 header draws
     * {{org_name_ne}} at font-weight="bold", and the matching text_fit spec measures
     * with NotoSansDevanagari-Bold.ttf — the exact weight, not a nearest-match. If the
     * Bold face is ever dropped, fontconfig would fall back to SemiBold/Regular while
     * the fitter keeps measuring the (now absent) Bold metrics.
     */
    public function test_devanagari_bold_face_is_present_for_the_bold_header(): void
    {
        $this->assertFileExists(
            resource_path('fonts/NotoSansDevanagari-Bold.ttf'),
            'The v2 header draws the Nepali org name at font-weight="bold" and text_fit measures with '.
            'NotoSansDevanagari-Bold.ttf; dropping that face decouples measurement from render.'
        );
    }

    /**
     * The legacy (non-selectable) layouts were deliberately left alone.
     *
     * NB: "left alone" does NOT mean they draw no org name — several DO (e.g.
     * institutional-portrait/front.svg draws {{org_name}}, {{org_name_ne}} and
     * {{org_tagline}}). What makes them safe is narrower and is exactly what this
     * test pins: they draw no {{*_size}} token and declare no `text_fit`, so
     * Renderer::textFitTokens() returns an empty map for them and their substituted
     * SVG is byte-identical to before this change. Their org name keeps its original
     * hard-coded font-size; only the two selectable presets opt into shrink-to-fit.
     * Pinning it here so "add fit to every layout" can't be done by halves.
     */
    public function test_untouched_legacy_layouts_declare_no_text_fit(): void
    {
        foreach (['institutional-portrait', 'horizontal-photo-left', 'vertical-badge',
            'premium-gradient', 'minimalist', 'modern-dark', 'photo-top-stack'] as $key) {
            $this->assertSame(
                [],
                config("id-cards.presets.{$key}.text_fit", []),
                "preset '{$key}' now declares text_fit — if that is intentional, its layout SVG must ".
                'consume the tokens too, and this list must be updated.'
            );
        }
    }
}
