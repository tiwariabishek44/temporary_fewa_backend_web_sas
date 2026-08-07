<?php

namespace Database\Seeders;

use App\Models\SduiLayout;
use App\Models\SduiLayoutNav;
use App\Models\SduiLayoutSection;
use Illuminate\Database\Seeder;

class SduiFederationLayoutSeeder extends Seeder
{
    public function run(): void
    {
        $layout = SduiLayout::updateOrCreate(
            ['key' => 'federation'],
            ['name' => 'Federation', 'description' => 'Federation org default layout', 'status' => 'published', 'version' => 1],
        );

        $layout->navItems()->delete();
        $layout->sections()->delete();

        $nav = [['home', 'Home'], ['training', 'Training'], ['business', 'Business'], ['about', 'About'], ['you', 'You']];
        foreach ($nav as $i => [$tabId, $label]) {
            SduiLayoutNav::create(['layout_id' => $layout->id, 'position' => $i, 'tab_id' => $tabId, 'label' => $label]);
        }

        // The composition in `docs/manifest/fixture/bootstrap.json`, in its order.
        // It used to stop after the two rails, so `membership_card` — the one
        // widget composed from the authenticated viewer, and the only one that
        // can leak one member's data to another — was never once exercised by
        // any live request.
        //
        // Only `admin` fields are configured. `viewer` fields come from
        // HomeFeedService; `app` fields (headings, "Read more", "Renew
        // membership") are chrome the app localises from its own ARB, so they are
        // neither seeded here nor sent on the wire. See the manifest's
        // `filled_by`, and `SduiManifest::withoutAppOwnedFields()`.
        $sections = [
            ['hero_banner', ['title' => 'Welcome', 'subtitle' => '', 'image_url' => '', 'action' => ['type' => 'switch_tab', 'target' => 'about']]],
            // `tiles` was []. A shortcuts widget with no tiles renders an empty
            // grid under a heading — the layout looked fine in the builder and
            // shipped a hole to the app.
            ['shortcuts', [
                'per_row' => 3,
                'tiles' => [
                    ['id' => 'training', 'label' => 'Training', 'icon' => 'school', 'action' => ['type' => 'switch_tab', 'target' => 'training']],
                    ['id' => 'business', 'label' => 'Business', 'icon' => 'store', 'action' => ['type' => 'switch_tab', 'target' => 'business']],
                    ['id' => 'about', 'label' => 'About', 'icon' => 'about', 'action' => ['type' => 'switch_tab', 'target' => 'about']],
                ],
            ]],
            // Self-hides for a guest or a signed-in non-member.
            ['membership_card', ['renew_action' => ['type' => 'route', 'target' => '/membership/renew']]],
            ['content_rail', ['source' => 'news', 'see_all_action' => ['type' => 'switch_tab', 'target' => 'about']]],
            ['content_rail', ['source' => 'notices']],
            ['info_card', [
                'title' => 'About the Federation',
                'body' => 'Advancing training, safety standards and member welfare.',
                'action' => ['type' => 'switch_tab', 'target' => 'about'],
            ]],
        ];
        foreach ($sections as $i => [$tag, $config]) {
            SduiLayoutSection::create(['layout_id' => $layout->id, 'surface' => 'home', 'position' => $i, 'widget_tag' => $tag, 'config' => $config]);
        }
    }
}
