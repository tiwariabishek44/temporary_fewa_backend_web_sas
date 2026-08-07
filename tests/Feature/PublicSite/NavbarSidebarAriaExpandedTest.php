<?php

namespace Tests\Feature\PublicSite;

use App\Models\ThemeSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use App\View\Components\Public\Navigation;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Public navbar — the sidebar toggle must report its drawer state to assistive
 * tech via aria-expanded.
 *
 * The bug: every variant shipped `aria-expanded="false"` in the markup and then
 * never touched it, so the attribute stayed "false" while the drawer was open —
 * a screen reader always announced the hamburger as collapsed. The drawer state
 * funnels through setHamburgerOpen(), called by both openSidebar() and
 * closeSidebar(), so that is where the attribute is now synced.
 *
 * SCOPE OF THESE ASSERTIONS: this suite has no JS runtime (the public layout is
 * vanilla JS, no Alpine, and the repo ships no jsdom/vitest), so the toggle
 * cannot actually be clicked here. These tests assert the two halves that are
 * observable from PHP:
 *   1. the rendered button really does start at aria-expanded="false", and
 *   2. the shipped script really does write aria-expanded from setHamburgerOpen's
 *      `open` argument, and both openSidebar/closeSidebar really do route
 *      through setHamburgerOpen.
 * Together those pin the wiring end-to-end; they do NOT execute it. A real click
 * assertion needs a browser-driven test.
 *
 * All four variants are covered because the block is duplicated byte-for-byte in
 * each — a fix applied to only some of them is the likely regression.
 */
class NavbarSidebarAriaExpandedTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<int, array{0: string}> */
    public static function variantProvider(): array
    {
        return [['classic'], ['centered'], ['compact'], ['dda']];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Theme::clear();
        Settings::flushCache();
    }

    private function setVariant(string $variant): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.navbar_variant'],
            ['value_string' => $variant, 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        Theme::clear();
    }

    /**
     * Render the variant's navbar, returning [markup, pushed 'scripts' content].
     *
     * The scripts stack is read inside View::render()'s callback because Laravel
     * flushes pushed state as soon as the top-level render finishes.
     *
     * @return array{0: string, 1: string}
     */
    private function renderVariant(string $variant): array
    {
        $this->setVariant($variant);

        $scripts = '';
        $markup = (new Navigation)->render()->render(function () use (&$scripts): void {
            $scripts = app('view')->yieldPushContent('scripts');
        });

        return [$markup, $scripts];
    }

    #[DataProvider('variantProvider')]
    public function test_sidebar_toggle_starts_collapsed(string $variant): void
    {
        [$markup] = $this->renderVariant($variant);

        $this->assertMatchesRegularExpression(
            '/<button[^>]*data-nav-sidebar-toggle[^>]*aria-expanded="false"/',
            $markup,
            "[{$variant}] the sidebar toggle must ship an initial aria-expanded=\"false\"",
        );
    }

    #[DataProvider('variantProvider')]
    public function test_sidebar_toggle_aria_expanded_is_synced_with_drawer_state(string $variant): void
    {
        [, $scripts] = $this->renderVariant($variant);

        $this->assertNotSame('', $scripts, "[{$variant}] expected the navbar to push a scripts block");

        // setHamburgerOpen() must derive the attribute from its `open` argument —
        // a hardcoded 'true'/'false' would not track the drawer.
        $this->assertMatchesRegularExpression(
            "/setAttribute\(\s*'aria-expanded'\s*,\s*open\s*\?\s*'true'\s*:\s*'false'\s*\)/",
            $scripts,
            "[{$variant}] setHamburgerOpen must write aria-expanded from its open argument",
        );

        // ...and it must do so before the hamburgerLines guard, which early-returns.
        $body = $this->setHamburgerOpenBody($scripts, $variant);
        $ariaPos = strpos($body, 'aria-expanded');
        $guardPos = strpos($body, 'return');
        $this->assertNotFalse($ariaPos, "[{$variant}] setHamburgerOpen does not touch aria-expanded");
        $this->assertNotFalse($guardPos, "[{$variant}] expected the hamburgerLines early-return guard");
        $this->assertLessThan(
            $guardPos,
            $ariaPos,
            "[{$variant}] aria-expanded must be set before the early-return guard, or it is skipped when the icon lines are absent",
        );

        // Both drawer transitions must route through setHamburgerOpen.
        $this->assertStringContainsString('setHamburgerOpen(true)', $scripts, "[{$variant}] openSidebar must mark the toggle expanded");
        $this->assertStringContainsString('setHamburgerOpen(false)', $scripts, "[{$variant}] closeSidebar must mark the toggle collapsed");
    }

    /** Extract the body of setHamburgerOpen() from the pushed script. */
    private function setHamburgerOpenBody(string $scripts, string $variant): string
    {
        $start = strpos($scripts, 'function setHamburgerOpen(open) {');
        $this->assertNotFalse($start, "[{$variant}] setHamburgerOpen() not found in the pushed script");

        $end = strpos($scripts, "\n    }", $start);
        $this->assertNotFalse($end, "[{$variant}] could not find the end of setHamburgerOpen()");

        return substr($scripts, $start, $end - $start);
    }
}
