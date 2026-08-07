<?php

namespace Tests\Unit\Sdui;

use App\Models\SduiLayout;
use App\Models\SduiLayoutNav;
use App\Models\SduiLayoutSection;
use App\Services\Sdui\SduiComposer;
use App\Services\Sdui\SduiVersionGate;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SduiComposerTest extends TestCase
{
    use RefreshDatabase;

    private function federationLayout(): SduiLayout
    {
        $l = SduiLayout::create(['key' => 'federation', 'name' => 'Federation', 'status' => 'published', 'version' => 3]);
        foreach ([['home', 'Home'], ['training', 'Training'], ['you', 'You']] as $i => [$t, $lbl]) {
            SduiLayoutNav::create(['layout_id' => $l->id, 'position' => $i, 'tab_id' => $t, 'label' => $lbl]);
        }
        SduiLayoutSection::create(['layout_id' => $l->id, 'surface' => 'home', 'position' => 0, 'widget_tag' => 'hero_banner', 'config' => ['title' => 'Welcome']]);
        SduiLayoutSection::create(['layout_id' => $l->id, 'surface' => 'home', 'position' => 1, 'widget_tag' => 'content_rail', 'config' => ['title' => 'Latest News', 'source' => 'news']]);
        SduiLayoutSection::create(['layout_id' => $l->id, 'surface' => 'home', 'position' => 2, 'widget_tag' => 'content_rail', 'config' => ['title' => 'Notices', 'source' => 'notices']]);

        return $l->fresh();
    }

    public function test_composes_home_sections_from_feed_with_module_gate(): void
    {
        $composer = new SduiComposer(new SduiVersionGate);
        $feed = [
            'latest_news' => [['title' => 'N1', 'published_at' => '2026-06-01', 'image_url' => 'a.png']],
            'latest_notices' => [], // empty → notices rail self-hides
        ];
        $modules = ['cms_pages' => true, 'events' => true, 'training' => true];

        $out = $composer->composeHome($this->federationLayout(), $feed, $modules, '1.4.0');

        $this->assertSame('home', $out['screen']);
        $this->assertSame('federation', $out['layout']);
        // hero_banner (static) + news rail (filled); notices rail dropped (empty source)
        $this->assertSame(['hero_banner', 'content_rail'], array_column($out['sections'], 'widget'));
        $this->assertSame(['title' => 'Welcome'], $out['sections'][0]['data']);

        // The rail sends its `source` **keyword**, never a heading. "Latest News"
        // vs "Notices" varies by kind, not by tenant, and the app has both
        // translated — sending text would strand a Nepali reader with an English
        // heading. Same rule as the nav: keywords travel, labels do not.
        $rail = $out['sections'][1]['data'];
        $this->assertSame('news', $rail['source']);
        $this->assertArrayNotHasKey('title', $rail);
        $this->assertSame('N1', $rail['items'][0]['title']);
        $this->assertSame('2026-06-01', $rail['items'][0]['meta']);
    }

    public function test_app_owned_chrome_is_stripped_from_every_section(): void
    {
        // `shortcuts.title`, `info_card.action_label`, `membership_card.renew_label`
        // are `filled_by: app` — the app owns and localises them. Legacy layouts
        // still carry the keys in `config`, so the composer strips from the
        // manifest rather than from a hand-kept list.
        $layout = $this->federationLayout();
        SduiLayoutSection::create(['layout_id' => $layout->id, 'surface' => 'home', 'position' => 3, 'widget_tag' => 'shortcuts', 'config' => [
            'title' => 'Quick Access',
            'eyebrow' => 'QUICK ACCESS',
            'per_row' => 3,
            'tiles' => [['id' => 'about', 'label' => 'About']],
        ]]);
        SduiLayoutSection::create(['layout_id' => $layout->id, 'surface' => 'home', 'position' => 4, 'widget_tag' => 'info_card', 'config' => [
            'title' => 'About us',
            'body' => 'Prose the admin genuinely wrote.',
            'action_label' => 'Read more',
        ]]);

        $out = (new SduiComposer(new SduiVersionGate))->composeHome(
            $layout,
            ['latest_news' => [['title' => 'N1', 'published_at' => '2026-06-01']]],
            ['cms_pages' => true],
            '1.4.0',
        );

        $data = array_combine(array_column($out['sections'], 'widget'), array_column($out['sections'], 'data'));

        $this->assertArrayNotHasKey('title', $data['shortcuts']);
        $this->assertArrayNotHasKey('eyebrow', $data['shortcuts']);
        $this->assertSame(3, $data['shortcuts']['per_row']);

        $this->assertArrayNotHasKey('action_label', $data['info_card']);
        // Editorial prose is still the admin's, and still travels.
        $this->assertSame('About us', $data['info_card']['title']);
        $this->assertSame('Prose the admin genuinely wrote.', $data['info_card']['body']);
    }

    public function test_home_drops_section_when_module_disabled(): void
    {
        $composer = new SduiComposer(new SduiVersionGate);
        $feed = ['latest_news' => [['title' => 'N1']], 'latest_notices' => [['title' => 'X']]];
        $modules = ['cms_pages' => false]; // news + notices both gated off

        $out = $composer->composeHome($this->federationLayout(), $feed, $modules, '1.4.0');

        $this->assertSame(['hero_banner'], array_column($out['sections'], 'widget'));
    }

    public function test_nav_keeps_module_enabled_tabs_in_order(): void
    {
        $composer = new SduiComposer(new SduiVersionGate);
        $out = $composer->composeNav($this->federationLayout(), ['training' => false], '1.4.0');

        // training gated off; home + you remain, in order
        $this->assertSame([['id' => 'home', 'label' => 'Home'], ['id' => 'you', 'label' => 'You']], $out['tabs']);
    }

    public function test_nav_gates_business_tab_by_business_directory_module(): void
    {
        $layout = SduiLayout::create(['key' => 'coop', 'name' => 'Coop', 'status' => 'published', 'version' => 1]);
        foreach ([['home', 'Home'], ['business', 'Business'], ['you', 'You']] as $i => [$t, $lbl]) {
            SduiLayoutNav::create(['layout_id' => $layout->id, 'position' => $i, 'tab_id' => $t, 'label' => $lbl]);
        }
        $layout = $layout->fresh();

        $composer = new SduiComposer(new SduiVersionGate);

        // When business_directory is disabled, business tab must be dropped
        $out = $composer->composeNav($layout, ['business_directory' => false], '1.4.0');
        $this->assertSame(
            [['id' => 'home', 'label' => 'Home'], ['id' => 'you', 'label' => 'You']],
            $out['tabs'],
            'business tab should be dropped when business_directory module is disabled',
        );

        // When business_directory is enabled, business tab must appear
        $out = $composer->composeNav($layout, ['business_directory' => true], '1.4.0');
        $ids = array_column($out['tabs'], 'id');
        $this->assertContains('business', $ids, 'business tab should be present when business_directory module is enabled');
    }
}
