<?php

namespace Database\Seeders;

use App\Models\SduiLayout;
use App\Models\SduiLayoutNav;
use App\Models\SduiLayoutSection;
use Illuminate\Database\Seeder;

/**
 * The `generic` layout.
 *
 * `SectorSeeder` sets the default `generic` sector's `default_layout_key` to
 * `'generic'`, and `SduiLayoutResolver` used to fall back to that same key — but
 * no seeder ever created it. Every tenant on the default sector that skipped the
 * provisioning auto-assign therefore got `404 sdui_layout_not_found` on both
 * `app/nav` and `app/screen/home`: a dead app, not an empty screen.
 *
 * Deliberately minimal and safe for any tenant: three tabs (satisfying the
 * home + you floor) and widgets that degrade to nothing when a tenant has no
 * content yet. Feed widgets self-hide when empty, so `info_card` is here to make
 * sure a brand-new tenant's home is never entirely blank.
 */
class SduiGenericLayoutSeeder extends Seeder
{
    public function run(): void
    {
        $layout = SduiLayout::updateOrCreate(
            ['key' => 'generic'],
            [
                'name' => 'Generic',
                'description' => 'Safe default for any org with no layout assigned',
                'status' => 'published',
                'version' => 1,
            ],
        );

        $layout->navItems()->delete();
        $layout->sections()->delete();

        $nav = [['home', 'Home'], ['membership', 'Members'], ['you', 'You']];
        foreach ($nav as $i => [$tabId, $label]) {
            SduiLayoutNav::create([
                'layout_id' => $layout->id, 'position' => $i, 'tab_id' => $tabId, 'label' => $label,
            ]);
        }

        $sections = [
            ['hero_banner', ['title' => 'Welcome', 'subtitle' => '']],
            ['content_rail', ['title' => 'Latest News', 'source' => 'news']],
            ['content_rail', ['title' => 'Notices', 'source' => 'notices']],
            ['info_card', ['title' => 'About', 'body' => 'Welcome to your organization.']],
        ];
        foreach ($sections as $i => [$tag, $config]) {
            SduiLayoutSection::create([
                'layout_id' => $layout->id, 'surface' => 'home',
                'position' => $i, 'widget_tag' => $tag, 'config' => $config,
            ]);
        }
    }
}
