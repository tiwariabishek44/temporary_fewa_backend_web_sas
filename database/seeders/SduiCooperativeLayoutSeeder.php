<?php

namespace Database\Seeders;

use App\Models\SduiLayout;
use App\Models\SduiLayoutNav;
use App\Models\SduiLayoutSection;
use Illuminate\Database\Seeder;

/**
 * The `cooperative` layout.
 *
 * `SectorSeeder` points the `cooperative` sector's `default_layout_key` at
 * `'cooperative'`, and no seeder ever created it — so a cooperative tenant that
 * skipped the provisioning auto-assign resolved to a layout that does not exist
 * and got a `404`. See `SduiGenericLayoutSeeder`.
 *
 * Mirrors the Flutter app's cooperative archetype: Home · Events · Loans ·
 * Membership · You. The `loans` tab is module-gated by the composer, so it
 * disappears for tenants without the loans module.
 */
class SduiCooperativeLayoutSeeder extends Seeder
{
    public function run(): void
    {
        $layout = SduiLayout::updateOrCreate(
            ['key' => 'cooperative'],
            [
                'name' => 'Cooperative',
                'description' => 'Cooperative org default layout',
                'status' => 'published',
                'version' => 1,
            ],
        );

        $layout->navItems()->delete();
        $layout->sections()->delete();

        $nav = [
            ['home', 'Home'], ['events', 'Events'], ['loans', 'Loans'],
            ['membership', 'Members'], ['you', 'You'],
        ];
        foreach ($nav as $i => [$tabId, $label]) {
            SduiLayoutNav::create([
                'layout_id' => $layout->id, 'position' => $i, 'tab_id' => $tabId, 'label' => $label,
            ]);
        }

        $sections = [
            ['hero_banner', ['title' => 'Welcome', 'subtitle' => '']],
            ['membership_card', []],
            ['content_rail', ['title' => 'Latest News', 'source' => 'news']],
            ['content_rail', ['title' => 'Upcoming Events', 'source' => 'events']],
            ['info_card', ['title' => 'About', 'body' => 'Welcome to your cooperative.']],
        ];
        foreach ($sections as $i => [$tag, $config]) {
            SduiLayoutSection::create([
                'layout_id' => $layout->id, 'surface' => 'home',
                'position' => $i, 'widget_tag' => $tag, 'config' => $config,
            ]);
        }
    }
}
