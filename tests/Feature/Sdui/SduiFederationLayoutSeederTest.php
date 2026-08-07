<?php

namespace Tests\Feature\Sdui;

use App\Models\SduiLayout;
use Database\Seeders\SduiFederationLayoutSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SduiFederationLayoutSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_federation_layout_idempotently(): void
    {
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class); // second run must not duplicate

        $layouts = SduiLayout::where('key', 'federation')->get();
        $this->assertCount(1, $layouts);

        $layout = $layouts->first();
        $this->assertSame(['home', 'training', 'business', 'about', 'you'], $layout->navItems->pluck('tab_id')->all());

        // The composition `docs/manifest/fixture/bootstrap.json` describes, in its
        // order. `membership_card` was missing until 2026-07-10, so the one widget
        // composed from the authenticated viewer never ran in any live request.
        $this->assertSame(
            ['hero_banner', 'shortcuts', 'membership_card', 'content_rail', 'content_rail', 'info_card'],
            $layout->sections->pluck('widget_tag')->all(),
        );
        $this->assertSame('news', $layout->sections[3]->config['source']);
        $this->assertSame('notices', $layout->sections[4]->config['source']);

        // Only the admin-authored fields are seeded; the viewer fields are the
        // composer's job. See the manifest's `filled_by`.
        $this->assertSame(
            ['renew_action'],
            array_keys($layout->sections[2]->config),
        );
    }
}
