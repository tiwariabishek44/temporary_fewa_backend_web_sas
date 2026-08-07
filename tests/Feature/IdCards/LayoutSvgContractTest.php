<?php

namespace Tests\Feature\IdCards;

use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Services\IdCards\QrCodeGenerator;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\Rendering\IdCardRendererDriver;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Cross-layout contract tests for the shipped ID-card SVGs.
 *
 * Locks two properties that are easy to regress when hand-editing a layout and
 * that nothing else in the suite would catch:
 *
 *  1. NO BACK PRINTS THE VERIFY URL AS TEXT. The human-readable verification URL
 *     was removed from every back: it is unreadable at card scale, goes stale the
 *     moment a tenant changes domain, and nobody types it. The QR — which encodes
 *     that same URL — is the verification affordance, so every back must still
 *     have one, drawn into a SQUARE slot. Asserted structurally on the source SVG
 *     *and* end-to-end on the SUBSTITUTED SVG, because Renderer::substitute() does
 *     a blind strtr() over the whole file: a stray {{verification_url}} left in an
 *     XML COMMENT would be happily replaced and leak the live URL into the output.
 *     Only the end-to-end assertion catches that.
 *
 *  2. EVERY FONT STACK NAMES A DEVANAGARI FAMILY. Cards rasterise via
 *     Imagick → librsvg, which resolves fonts through fontconfig/Pango and IGNORES
 *     the base64 @font-face block Renderer::fontStyleBlock() embeds — that block
 *     only ever served the browser previews, which is precisely why Nepali looked
 *     perfect in preview while every printed card rendered tofu (□□□). A layout
 *     whose stack names only Latin families is one apk change away from tofu
 *     again, so the requirement is pinned in the markup itself.
 *
 * @see Dockerfile — runtime font install (repo TTFs → /usr/share/fonts + fc-cache + build guards)
 * @see docker/fonts/local.conf — weak Devanagari fallback for fontconfig
 */
class LayoutSvgContractTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Families that provide Devanagari coverage. Both the Sans (most layouts) and
     * the Serif (the NCDA card, which reproduces a traditional serif print type)
     * faces are baked into the image's fontconfig, so a stack naming EITHER is
     * safe from tofu. The invariant is "names *a* baked Devanagari family", not a
     * specific one.
     */
    private const DEVANAGARI_FAMILIES = ['Noto Sans Devanagari', 'Noto Serif Devanagari'];

    /** @var object{svgs: array<int,string>} */
    private object $spy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->spy = new class implements IdCardRendererDriver
        {
            /** @var array<int,string> */
            public array $svgs = [];

            public function render(string $svg, array $options = []): string
            {
                $this->svgs[] = $svg;

                return "\x89PNG\r\n\x1a\n";
            }
        };
    }

    private function renderer(): Renderer
    {
        return new Renderer($this->spy, app(FilesystemFactory::class));
    }

    // ─────────────────────────────────────────────────────────────
    // Providers
    //
    // Data providers run BEFORE the application boots, so config()/resource_path()
    // are unavailable here — read the config file and the layout dir straight off
    // disk instead.
    // ─────────────────────────────────────────────────────────────

    private static function repoRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string, array<string, mixed>> */
    private static function presets(): array
    {
        $config = require self::repoRoot().'/config/id-cards.php';

        return $config['presets'] ?? [];
    }

    private static function layoutPath(string $key, string $side): string
    {
        return self::repoRoot()."/resources/idcards/layouts/{$key}/{$side}.svg";
    }

    /**
     * Every preset that ships a back.
     *
     * @return array<string, array{0: string}>
     */
    public static function backPresetProvider(): array
    {
        $cases = [];

        foreach (self::presets() as $key => $preset) {
            if (($preset['has_back'] ?? false) === true) {
                $cases[$key] = [$key];
            }
        }

        return $cases;
    }

    /**
     * Every shipped layout SVG, as "<key>/<side>".
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function layoutSideProvider(): array
    {
        $cases = [];

        foreach (array_keys(self::presets()) as $key) {
            foreach (['front', 'back'] as $side) {
                if (file_exists(self::layoutPath($key, $side))) {
                    $cases["{$key}/{$side}"] = [$key, $side];
                }
            }
        }

        return $cases;
    }

    /**
     * Strip XML comments so structural assertions run against the DRAWN markup
     * only — the removal is deliberately explained in comments inside several
     * backs, and those explanations must not be mistaken for live text nodes.
     */
    private function drawnMarkup(string $svg): string
    {
        return preg_replace('/<!--.*?-->/s', '', $svg) ?? $svg;
    }

    // ─────────────────────────────────────────────────────────────
    // 1. No back draws the verification URL — but every back keeps its QR
    // ─────────────────────────────────────────────────────────────

    /**
     * @dataProvider backPresetProvider
     */
    public function test_back_svg_has_no_verification_url_text_node(string $key): void
    {
        $path = self::layoutPath($key, 'back');
        $this->assertFileExists($path, "preset '{$key}' declares has_back but ships no back.svg");

        $drawn = $this->drawnMarkup((string) file_get_contents($path));

        $this->assertStringNotContainsString(
            '{{verification_url}}',
            $drawn,
            "{$key}/back.svg still draws the {{verification_url}} token — the human-readable ".
            'verify URL was removed from every back; the QR is the verification affordance.'
        );

        // The old nodes carried data-field="verification_url" — make sure none survives
        // (e.g. re-added on a <tspan>, or with the token spelled differently).
        $this->assertStringNotContainsString(
            'data-field="verification_url"',
            $drawn,
            "{$key}/back.svg still carries a verification_url text node."
        );
    }

    /**
     * @dataProvider backPresetProvider
     */
    public function test_back_svg_still_renders_the_qr(string $key): void
    {
        $drawn = $this->drawnMarkup((string) file_get_contents(self::layoutPath($key, 'back')));

        $this->assertStringContainsString(
            '{{qr}}',
            $drawn,
            "{$key}/back.svg lost its QR — removing the printed URL must never remove the QR, ".
            'which is now the ONLY way to verify the card.'
        );
    }

    /**
     * The QR must be drawn into a SQUARE box. Several backs previously drew the
     * square QR bitmap into a 200x140 / 160x110 slot, letterboxing it.
     *
     * @dataProvider backPresetProvider
     */
    public function test_back_qr_slot_is_square(string $key): void
    {
        $drawn = $this->drawnMarkup((string) file_get_contents(self::layoutPath($key, 'back')));

        preg_match_all('/<image\b[^>]*>/', $drawn, $images);

        $qrTags = array_values(array_filter(
            $images[0] ?? [],
            fn (string $tag): bool => str_contains($tag, '{{qr}}')
        ));

        $this->assertNotEmpty($qrTags, "{$key}/back.svg has no <image> bound to {{qr}}");

        foreach ($qrTags as $tag) {
            preg_match('/\bwidth="([\d.]+)"/', $tag, $w);
            preg_match('/\bheight="([\d.]+)"/', $tag, $h);

            $this->assertNotEmpty($w, "{$key}/back.svg QR <image> has no width");
            $this->assertNotEmpty($h, "{$key}/back.svg QR <image> has no height");

            $this->assertSame(
                (float) $w[1],
                (float) $h[1],
                "{$key}/back.svg draws the QR into a {$w[1]}x{$h[1]} box — a square QR bitmap ".
                'letterboxed into a non-square slot renders distorted and scans badly.'
            );
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 2. Every font stack names a Devanagari family
    // ─────────────────────────────────────────────────────────────

    /**
     * @dataProvider layoutSideProvider
     */
    public function test_every_font_stack_names_a_devanagari_family(string $key, string $side): void
    {
        $svg = $this->drawnMarkup((string) file_get_contents(self::layoutPath($key, $side)));

        // Both spellings used across the layouts:
        //   font-family="Noto Sans, Noto Sans Devanagari, sans-serif"        (presentation attribute)
        //   text { font-family: 'Noto Sans', 'Noto Sans Devanagari', … }     (<style> block)
        preg_match_all('/font-family\s*[=:]\s*"?([^";}]+)/i', $svg, $matches);

        $stacks = array_map('trim', $matches[1] ?? []);

        $this->assertNotEmpty($stacks, "{$key}/{$side}.svg declares no font-family at all");

        foreach ($stacks as $stack) {
            $namesDevanagari = false;
            foreach (self::DEVANAGARI_FAMILIES as $family) {
                if (str_contains($stack, $family)) {
                    $namesDevanagari = true;

                    break;
                }
            }

            $this->assertTrue(
                $namesDevanagari,
                "{$key}/{$side}.svg font stack \"{$stack}\" names no Devanagari family. Cards ".
                'rasterise through librsvg/Pango, which ignores the base64 @font-face block — a '.
                'Latin-only stack is how Nepali text ended up as tofu (□□□) on every tenant.'
            );
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 3. Every "hide if blank" <g data-field="…"> group is FLAT
    // ─────────────────────────────────────────────────────────────

    /**
     * Renderer::stripBlankFieldGroups() matches `<g data-field="…">…</g>` with a
     * NON-GREEDY regex that stops at the FIRST `</g>` it finds. A group that
     * nests another `<g>` inside it (e.g. an icon wrapper next to a label) breaks
     * that matcher two ways at once: the row silently fails to hide (the whole
     * reason the mechanism exists), AND the SVG's tag balance gets corrupted
     * (only the inner `</g>` is consumed, orphaning the wrapped `<text>` elements
     * outside any group with a dangling extra `</g>` left behind) — which can
     * break rendering entirely for that card. This is a repo-wide structural
     * invariant, not specific to institutional-portrait-v2's field-slot picker
     * rows: any future `data-field` group, on any layout, must stay flat (leaf
     * markup — `<text>`, `<line>`, `<image>` — only, never a nested `<g>`).
     *
     * @dataProvider layoutSideProvider
     */
    public function test_data_field_groups_never_nest_another_group(string $key, string $side): void
    {
        $svg = $this->drawnMarkup((string) file_get_contents(self::layoutPath($key, $side)));

        $this->assertNoNestedGroupInsideDataFieldGroups($svg, "{$key}/{$side}.svg");
    }

    /**
     * Walks the SVG's `<g ...>`/`</g>` tags in document order to find, for every
     * `<g data-field="…">` opening tag, its TRUE depth-matched closing tag (not
     * merely the first one) — the same tag-balance-aware approach
     * stripBlankFieldGroups() itself does NOT do (by design, for simplicity; that
     * is exactly the constraint this test enforces on the SVGs instead). Fails
     * if any `<g>` opens between a `data-field` group's start and its real end.
     */
    private function assertNoNestedGroupInsideDataFieldGroups(string $svg, string $context): void
    {
        if (! preg_match_all('/<g\s+data-field="[^"]*"/', $svg, $opens, PREG_OFFSET_CAPTURE)) {
            $this->assertTrue(true, "{$context}: no data-field groups on this layout/side — nothing to check");

            return;
        }

        preg_match_all('/<g\b[^>]*>|<\/g>/', $svg, $allTags, PREG_OFFSET_CAPTURE);
        $tags = $allTags[0];

        foreach ($opens[0] as [, $openOffset]) {
            $startIndex = null;
            foreach ($tags as $i => [, $offset]) {
                if ($offset === $openOffset) {
                    $startIndex = $i;

                    break;
                }
            }
            $this->assertNotNull($startIndex, "{$context}: could not locate a data-field <g> tag while scanning");

            $depth = 0;
            $nestedFound = false;

            for ($i = $startIndex; $i < count($tags); $i++) {
                if (str_starts_with($tags[$i][0], '</g>')) {
                    $depth--;
                    if ($depth === 0) {
                        break; // this data-field group's real closing tag
                    }
                } else {
                    $depth++;
                    if ($depth > 1) {
                        $nestedFound = true;
                    }
                }
            }

            $this->assertFalse(
                $nestedFound,
                "{$context}: a <g data-field=\"...\"> group contains a NESTED <g>. ".
                "Renderer::stripBlankFieldGroups()'s non-greedy matcher stops at the FIRST </g>, so this would ".
                'silently fail to hide the row AND corrupt the SVG\'s tag balance. Keep the group flat — leaf '.
                'markup only (<text>, <line>, <image>), never a nested <g>.'
            );
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 4. End-to-end: the SUBSTITUTED back never contains the verify URL
    // ─────────────────────────────────────────────────────────────

    /**
     * The belt-and-braces check. Renderer::substitute() strtr()s the whole file,
     * comments included, so this is what proves the live URL cannot reach a
     * rendered card (or a preview SVG served to a browser) by ANY route — token,
     * comment, or leftover attribute.
     *
     * @dataProvider backPresetProvider
     */
    public function test_substituted_back_contains_no_verification_url(string $key): void
    {
        Storage::fake('private');

        $template = IdCardTemplate::factory()->create([
            'preset_key' => $key,
            'layout_key' => $key,
            'has_back' => true,
        ]);

        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'serial' => 'IDC-20260701-CONTRACT',
            'valid_from' => '2026-07-01',
            'valid_until' => '2027-06-30',
        ]);

        $this->renderer()->render($template, $issue, [
            'name' => 'नौल बहादुर घर्ती मगर',
            'member_code' => 'RSS-0336-00007',
        ]);

        $this->assertCount(2, $this->spy->svgs, "{$key}: front + back should both render");
        $back = $this->spy->svgs[1];

        $this->assertStringNotContainsString(
            '/verify/id-card/',
            $back,
            "{$key}/back.svg leaks the verification URL into the rendered SVG. If this fires while ".
            'the DRAWN markup is clean, the culprit is a {{verification_url}} token left inside an '.
            'XML COMMENT — substitute() strtr()s comments too.'
        );

        $this->assertStringNotContainsString($issue->verificationUrl(), $back);

        // …while the QR (which ENCODES that URL) is still embedded as a data URI.
        $this->assertStringContainsString('data:image/', $back, "{$key}: back lost its QR image");
    }

    /**
     * Removing the printed URL must not remove the VERIFICATION — the QR still has
     * to encode the very same verificationUrl(). This is the guard that stops a
     * future "tidy-up" from also dropping the QR payload.
     */
    public function test_qr_still_encodes_the_verification_url(): void
    {
        Storage::fake('private');
        config(['id-cards.renderer.driver' => 'fake']);

        $template = IdCardTemplate::factory()->create([
            'preset_key' => 'institutional-portrait-v2',
            'layout_key' => 'institutional-portrait-v2',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
        ]);
        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'serial' => 'IDC-20260701-QRURL',
        ]);

        $mock = Mockery::mock(QrCodeGenerator::class);
        $mock->shouldReceive('generate')
            ->with($issue->verificationUrl(), Mockery::type('int'))
            ->atLeast()->once()
            ->andReturn('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkAAIAAAoAAv/lxKUAAAAASUVORK5CYII=');
        $this->app->instance(QrCodeGenerator::class, $mock);

        $this->renderer()->render($template, $issue, ['name' => 'Test User']);

        // Reaching here without a Mockery expectation failure proves the QR payload
        // is still the verification URL, even though no layout prints it as text.
        $this->assertStringContainsString('/verify/id-card/IDC-20260701-QRURL', $issue->verificationUrl());
    }
}
