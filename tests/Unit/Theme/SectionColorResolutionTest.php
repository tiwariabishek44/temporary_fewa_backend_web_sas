<?php

namespace Tests\Unit\Theme;

use App\Support\Theme\PageSectionLayout;
use Tests\TestCase;

class SectionColorResolutionTest extends TestCase
{
    public function test_expand_recipe_resolves_at_refs_and_passes_literals(): void
    {
        $global = ['primary' => '#111111', 'footer_background' => '#000000'];
        $out = PageSectionLayout::expandRecipe(
            ['background' => '@primary', 'text' => '#FFFFFF', 'surface' => '@missing'],
            $global
        );
        $this->assertSame(['text' => '#FFFFFF', 'background' => '#111111'], $out);
    }

    public function test_inherit_and_empty_return_no_override(): void
    {
        $this->assertSame([], PageSectionLayout::resolveSectionColors(['color_scheme' => 'inherit'], ['primary' => '#111111']));
        $this->assertSame([], PageSectionLayout::resolveSectionColors([], ['primary' => '#111111']));
    }

    public function test_custom_uses_sanitized_entry_colors(): void
    {
        $out = PageSectionLayout::resolveSectionColors(
            ['color_scheme' => 'custom', 'colors' => ['background' => '#0F172A', 'success' => '#fff', 'text' => '#FFFFFF']],
            []
        );
        $this->assertSame(['text' => '#FFFFFF', 'background' => '#0F172A'], $out);
    }

    public function test_named_scheme_expands_against_global(): void
    {
        $out = PageSectionLayout::resolveSectionColors(['color_scheme' => 'brand'], ['primary' => '#1D4ED8']);
        $this->assertSame('#1D4ED8', $out['background']);
        $this->assertSame('#FFFFFF', $out['text']);
    }

    public function test_unknown_scheme_falls_back_to_inherit(): void
    {
        $this->assertSame([], PageSectionLayout::resolveSectionColors(['color_scheme' => 'no-such'], ['primary' => '#111111']));
    }

    public function test_merge_color_overlay_sets_and_clears_fields(): void
    {
        $overlay = [
            ['key' => 'banner', 'variant' => 'split', 'visible' => true, 'order' => 0],
            ['key' => 'welcome', 'color_scheme' => 'brand', 'colors' => []],
        ];

        $merged = PageSectionLayout::mergeColorOverlay($overlay, [
            'banner' => ['color_scheme' => 'custom', 'colors' => ['background' => '#0F172A']],
            'welcome' => ['color_scheme' => 'inherit', 'colors' => []],
        ]);

        $byKey = collect($merged)->keyBy('key');

        // banner: keeps variant/visible/order, gains custom colors
        $this->assertSame('split', $byKey['banner']['variant']);
        $this->assertSame('custom', $byKey['banner']['color_scheme']);
        $this->assertSame(['background' => '#0F172A'], $byKey['banner']['colors']);

        // welcome: reverted to inherit, entry had only color fields → dropped entirely
        $this->assertArrayNotHasKey('welcome', $byKey->all());
    }
}
