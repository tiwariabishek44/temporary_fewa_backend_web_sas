<?php

namespace Tests\Unit\Sdui;

use App\Support\Sdui\SduiManifest;
use Tests\TestCase;

/**
 * What a superadmin may actually type.
 *
 * The layout builder still edits every widget's config as a raw JSON textarea,
 * because the manifest could not distinguish a field an admin authors from one
 * the server fills. `content_rail.items` and `membership_card.member_name` are
 * both `required: true` — and neither is authorable. Manifest v1.1's `filled_by`
 * makes that difference legible, which is what schema-driven forms need.
 */
class SduiManifestAdminSchemaTest extends TestCase
{
    private SduiManifest $manifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manifest = new SduiManifest;
    }

    private function names(string $tag): array
    {
        return array_column($this->manifest->adminSchema($tag), 'name');
    }

    public function test_membership_card_offers_only_the_call_to_action(): void
    {
        // Everything else comes from the authenticated member. The composer used
        // to echo whatever an admin typed here. `renew_label` is chrome the app
        // localises, so the form no longer asks for it either.
        $this->assertSame(['renew_action'], $this->names('membership_card'));
    }

    public function test_feed_widgets_ask_for_the_source_but_never_the_items(): void
    {
        $railFields = $this->names('content_rail');

        $this->assertContains('source', $railFields);
        $this->assertNotContains('items', $railFields, 'the composer fills these from the feed');
        // The heading follows from `source`. The app has "Latest News" and
        // "Notices" translated; an admin typing either can only get it wrong.
        $this->assertNotContains('title', $railFields);

        $this->assertSame(['source'], $this->names('update_list'));
    }

    public function test_editorial_widgets_expose_their_prose_but_not_their_chrome(): void
    {
        // Genuinely tenant-specific prose stays the admin's.
        $this->assertSame(
            ['title', 'subtitle', 'image_url', 'action'],
            $this->names('hero_banner'),
        );
        // ...but `action_label` ("Read more") is the same for every tenant.
        $this->assertSame(
            ['title', 'body', 'image_url', 'action'],
            $this->names('info_card'),
        );
        // `shortcuts` is chrome all the way down except its tiles.
        $this->assertSame(['per_row', 'tiles'], $this->names('shortcuts'));
    }

    public function test_app_owned_fields_are_never_offered_to_an_admin(): void
    {
        $chrome = [
            'shortcuts' => ['title', 'eyebrow'],
            'content_rail' => ['title'],
            'update_list' => ['title'],
            'info_card' => ['action_label'],
            'membership_card' => ['renew_label'],
        ];

        foreach ($chrome as $tag => $fields) {
            $this->assertSame($fields, $this->manifest->appOwnedFields($tag));
            foreach ($fields as $field) {
                $this->assertNotContains($field, $this->names($tag));
            }
        }

        $this->assertSame([], $this->manifest->appOwnedFields('hero_banner'));
        $this->assertSame([], $this->manifest->appOwnedFields('sports_scoreboard'));
    }

    public function test_stripping_app_owned_fields_leaves_everything_else(): void
    {
        $stripped = $this->manifest->withoutAppOwnedFields('info_card', [
            'title' => 'About us',
            'body' => 'Prose.',
            'action_label' => 'Read more',
            'action' => ['type' => 'switch_tab', 'target' => 'about'],
        ]);

        $this->assertSame(['title', 'body', 'action'], array_keys($stripped));
    }

    public function test_required_admin_fields_exclude_the_ones_nobody_types(): void
    {
        // `items` is required in the payload; a human never supplies it. Saving a
        // layout must not demand it. Nor `title`, which the app supplies.
        $this->assertSame(['source'], $this->manifest->requiredAdminFields('content_rail'));
        $this->assertSame([], $this->manifest->requiredAdminFields('membership_card'));
        $this->assertSame(['title'], $this->manifest->requiredAdminFields('hero_banner'));
    }

    public function test_a_blank_config_seeds_defaults_and_empty_lists(): void
    {
        $shortcuts = $this->manifest->blankConfig('shortcuts');

        $this->assertSame(3, $shortcuts['per_row'], 'declared default');
        $this->assertSame([], $shortcuts['tiles'], 'lists start empty');
        $this->assertArrayNotHasKey('title', $shortcuts, 'chrome is not an admin field');

        // Never seeds a field the admin cannot fill.
        $this->assertArrayNotHasKey('items', $this->manifest->blankConfig('content_rail'));
    }

    public function test_an_unknown_widget_yields_nothing_rather_than_throwing(): void
    {
        $this->assertSame([], $this->manifest->adminSchema('sports_scoreboard'));
        $this->assertSame([], $this->manifest->blankConfig('sports_scoreboard'));
    }
}
