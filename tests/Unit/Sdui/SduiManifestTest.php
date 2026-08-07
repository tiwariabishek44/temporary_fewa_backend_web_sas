<?php

namespace Tests\Unit\Sdui;

use App\Support\Sdui\SduiManifest;
use Tests\TestCase;

class SduiManifestTest extends TestCase
{
    private SduiManifest $manifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manifest = new SduiManifest();
    }

    // -------------------------------------------------------------------------
    // navTags()
    // -------------------------------------------------------------------------

    public function test_nav_tags_is_non_empty(): void
    {
        $this->assertNotEmpty($this->manifest->navTags());
    }

    public function test_every_nav_tag_entry_has_the_five_required_keys(): void
    {
        $required = ['tag', 'label', 'required', 'surface_type', 'min_app_version'];

        foreach ($this->manifest->navTags() as $nav) {
            foreach ($required as $key) {
                $this->assertArrayHasKey($key, $nav, "Nav entry missing key: {$key}");
            }
        }
    }

    public function test_home_nav_tag_is_required_and_has_sdui_surface_type(): void
    {
        $home = $this->manifest->navTag('home');

        $this->assertNotNull($home);
        $this->assertTrue($home['required']);
        $this->assertSame('sdui', $home['surface_type']);
    }

    public function test_you_nav_tag_is_required_but_is_a_conventional_page(): void
    {
        $you = $this->manifest->navTag('you');

        $this->assertNotNull($you);
        // `you` must be present in every nav (the floor) …
        $this->assertTrue($you['required']);
        // … but it is NOT server-composed. It renders the app's compiled YouPage.
        // Only `home` is SDUI today. The hand-edited manifest copy claimed
        // otherwise; the generated manifest is the source of truth.
        $this->assertSame('page', $you['surface_type']);
    }

    public function test_loans_nav_tag_has_page_surface_type_and_is_not_required(): void
    {
        $loans = $this->manifest->navTag('loans');

        $this->assertNotNull($loans, 'loans nav tag not found in manifest');
        $this->assertSame('page', $loans['surface_type']);
        $this->assertFalse($loans['required']);
    }

    public function test_only_home_is_server_composed(): void
    {
        // Every other tab, `you` included, renders a compiled page. The app has
        // exactly one SDUI surface today.
        $sduiTags = ['home'];

        foreach ($this->manifest->navTags() as $nav) {
            if (in_array($nav['tag'], $sduiTags, true)) {
                $this->assertSame('sdui', $nav['surface_type']);
            } else {
                $this->assertSame('page', $nav['surface_type'], "{$nav['tag']} should be a page");
            }
        }
    }

    // -------------------------------------------------------------------------
    // homeWidgets()
    // -------------------------------------------------------------------------

    public function test_home_widgets_is_non_empty(): void
    {
        $this->assertNotEmpty($this->manifest->homeWidgets());
    }

    public function test_home_widgets_includes_hero_banner(): void
    {
        $tags = array_column($this->manifest->homeWidgets(), 'tag');

        $this->assertContains('hero_banner', $tags);
    }

    public function test_every_home_widget_has_a_schema_array(): void
    {
        foreach ($this->manifest->homeWidgets() as $widget) {
            $this->assertArrayHasKey('schema', $widget, "Widget {$widget['tag']} missing schema key");
            $this->assertIsArray($widget['schema']);
        }
    }

    public function test_every_home_widget_has_required_keys(): void
    {
        $required = ['tag', 'label', 'surface', 'description', 'min_app_version', 'schema_version', 'schema'];

        foreach ($this->manifest->homeWidgets() as $widget) {
            foreach ($required as $key) {
                $this->assertArrayHasKey($key, $widget, "Widget {$widget['tag']} missing key: {$key}");
            }
        }
    }

    // -------------------------------------------------------------------------
    // widget()
    // -------------------------------------------------------------------------

    public function test_widget_returns_hero_banner_with_schema(): void
    {
        $widget = $this->manifest->widget('hero_banner');

        $this->assertIsArray($widget);
        $this->assertArrayHasKey('schema', $widget);
        $this->assertIsArray($widget['schema']);
        $this->assertNotEmpty($widget['schema']);
    }

    public function test_widget_returns_null_for_unknown_tag(): void
    {
        $this->assertNull($this->manifest->widget('nope'));
    }

    // -------------------------------------------------------------------------
    // appVersion() / manifestVersion()
    // -------------------------------------------------------------------------

    public function test_app_version_returns_a_non_empty_string(): void
    {
        $this->assertIsString($this->manifest->appVersion());
        $this->assertNotEmpty($this->manifest->appVersion());
    }

    public function test_manifest_version_returns_a_non_empty_string(): void
    {
        $this->assertIsString($this->manifest->manifestVersion());
        $this->assertNotEmpty($this->manifest->manifestVersion());
    }

    // -------------------------------------------------------------------------
    // navTag()
    // -------------------------------------------------------------------------

    public function test_nav_tag_returns_null_for_unknown_tag(): void
    {
        $this->assertNull($this->manifest->navTag('nonexistent'));
    }

    public function test_nav_tag_returns_entry_for_known_tag(): void
    {
        $result = $this->manifest->navTag('training');

        $this->assertIsArray($result);
        $this->assertSame('training', $result['tag']);
    }
}
