<?php

namespace Tests\Feature\Theme;

use App\Support\Theme\PageSectionLayout;
use Tests\TestCase;

/**
 * Wave 3 — editor rows power the superadmin section editor. Unlike resolve(),
 * editorRows() is pure (takes an explicit overlay, no DB) and INCLUDES hidden
 * sections plus each section's allowed variants, so the admin can see and
 * toggle everything.
 */
class PageSectionEditorRowsTest extends TestCase
{
    public function test_editor_rows_with_empty_overlay_lists_all_sections_in_canonical_order(): void
    {
        $rows = PageSectionLayout::editorRows('home', []);

        $this->assertSame(
            array_keys(config('home_sections.home')),
            array_column($rows, 'key')
        );

        foreach ($rows as $row) {
            $this->assertTrue($row['visible']);
            // welcome's canonical default is the gold banner-gold variant; all others default to 'default'.
            $expectedVariant = $row['key'] === 'welcome' ? 'banner-gold' : 'default';
            $this->assertSame($expectedVariant, $row['variant']);
            $this->assertNotEmpty($row['variants']);
            $this->assertArrayHasKey('label', $row);
        }
    }

    public function test_editor_rows_include_hidden_sections(): void
    {
        $rows = collect(PageSectionLayout::editorRows('home', [
            ['key' => 'vision', 'visible' => false],
        ]))->keyBy('key');

        $this->assertArrayHasKey('vision', $rows->all(), 'hidden sections must still appear in the editor');
        $this->assertFalse($rows['vision']['visible']);
    }

    public function test_editor_rows_apply_overlay_order_and_variant(): void
    {
        $rows = PageSectionLayout::editorRows('home', [
            ['key' => 'president', 'order' => -1],
            ['key' => 'who_we_are', 'variant' => 'image-left'],
        ]);

        $this->assertSame('president', $rows[0]['key'], 'president moved to front');

        $byKey = collect($rows)->keyBy('key');
        $this->assertSame('image-left', $byKey['who_we_are']['variant']);
    }

    public function test_editor_rows_coerce_invalid_variant_to_default(): void
    {
        $rows = collect(PageSectionLayout::editorRows('home', [
            ['key' => 'who_we_are', 'variant' => 'nope'],
        ]))->keyBy('key');

        $this->assertSame('default', $rows['who_we_are']['variant']);
    }
}
