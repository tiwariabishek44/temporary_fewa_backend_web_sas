<?php

namespace Tests\Unit\Services\IdCards;

use App\Models\AppSetting;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\Membership;
use App\Services\IdCards\IssueService;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\Rendering\IdCardRendererDriver;
use App\Services\IdCards\TemplateService;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * T2 (immutable versioning) + T3 (default seeding) service-level coverage.
 *
 * Runs against the phpunit test DB with the `fake` render driver. The "old
 * stays old" proof captures the SVG handed to a recording driver and asserts
 * the OLD colour is substituted even after a new default version is minted.
 */
class TemplateVersioningTest extends TestCase
{
    use RefreshDatabase;

    private function recordingRenderer(array &$captured): Renderer
    {
        $driver = new class($captured) implements IdCardRendererDriver
        {
            public function __construct(private array &$captured) {}

            public function render(string $svg, array $options = []): string
            {
                $this->captured[] = $svg;

                // Minimal valid 1x1 PNG.
                return base64_decode(
                    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkAAIAAAoAAv/lxKUAAAAASUVORK5CYII='
                );
            }
        };

        return new Renderer($driver, app('filesystem'));
    }

    public function test_creating_a_version_never_mutates_old_row_and_old_card_re_renders_old_colours(): void
    {
        $service = app(TemplateService::class);

        // v1: the design an already-issued card was rendered from.
        $v1 = $service->createVersion('vertical-standard', [
            'name' => 'Design v1',
            'primary_color' => '#111111',
            'secondary_color' => '#222222',
            'accent_color' => '#333333',
        ], null);

        $member = Member::factory()->create();
        $oldIssue = IdCardIssue::factory()->for($v1, 'template')->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'valid_from' => now()->toDateString(),
            'payload_json' => ['name' => 'Old Holder', 'member_code' => 'M-OLD'],
        ]);

        // v2: a branding change — a NEW row, flipped to default.
        $v2 = $service->createVersion('vertical-standard', [
            'name' => 'Design v2',
            'primary_color' => '#999999',
            'secondary_color' => '#888888',
            'accent_color' => '#777777',
        ], null);

        $this->assertNotSame($v1->id, $v2->id, 'a new version must be a new row');
        $this->assertTrue($v2->fresh()->is_default, 'newest version becomes default');
        $this->assertFalse($v1->fresh()->is_default, 'old version demoted');

        // Old row is byte-for-byte unchanged and the issue still points at it.
        $this->assertSame('#111111', $v1->fresh()->primary_color);
        $this->assertSame($v1->id, $oldIssue->fresh()->template_id);

        // Forced re-render of the OLD issue reproduces the OLD colour.
        $captured = [];
        $renderer = $this->recordingRenderer($captured);
        $freshTemplate = IdCardTemplate::findOrFail($oldIssue->template_id);
        $renderer->render($freshTemplate, $oldIssue->fresh(), $oldIssue->payload_json);

        $this->assertNotEmpty($captured);
        $this->assertStringContainsString('#111111', $captured[0], 'old card must render OLD primary colour');
        $this->assertStringNotContainsString('#999999', $captured[0], 'old card must NOT pick up new colour');
    }

    public function test_new_membership_picks_the_new_default_version(): void
    {
        Queue::fake();
        $service = app(TemplateService::class);

        $service->createVersion('vertical-standard', ['name' => 'v1', 'primary_color' => '#111111'], null);
        $v2 = $service->createVersion('vertical-standard', ['name' => 'v2', 'primary_color' => '#999999'], null);

        $member = Member::factory()->create();
        $membership = Membership::withoutEvents(fn () => Membership::factory()->create([
            'member_id' => $member->id,
            'status' => 'active',
        ]));

        $issue = app(IssueService::class)->autoIssueForMembership($membership);

        $this->assertNotNull($issue);
        $this->assertSame($v2->id, $issue->template_id, 'a new membership must use the newest default version');
    }

    public function test_seed_default_creates_exactly_one_default_and_is_idempotent(): void
    {
        $service = app(TemplateService::class);

        $this->assertSame(0, IdCardTemplate::query()->count());

        $first = $service->seedDefaultForTenant();

        $this->assertNotNull($first);
        $this->assertTrue($first->is_default);
        $this->assertSame('vertical-standard', $first->preset_key);
        $this->assertSame(1, IdCardTemplate::query()->count());
        $this->assertSame(1, IdCardTemplate::query()->where('is_default', true)->count());

        // Idempotent: a second call is a no-op.
        $second = $service->seedDefaultForTenant();

        $this->assertNull($second);
        $this->assertSame(1, IdCardTemplate::query()->count());
    }

    public function test_seed_default_auto_fills_theme_colours_and_org_name(): void
    {
        Theme::saveColorOverrides([
            'primary' => '#0A0B0C',
            'secondary' => '#0D0E0F',
            'accent' => '#101112',
        ]);
        AppSetting::updateValue('org.name_en', ['value_string' => 'Acme Org']);
        Settings::flushCache();

        $template = app(TemplateService::class)->seedDefaultForTenant();

        $this->assertNotNull($template);
        $this->assertSame('#0A0B0C', $template->primary_color);
        $this->assertSame('#0D0E0F', $template->secondary_color);
        $this->assertSame('#101112', $template->accent_color);
        $this->assertSame('Acme Org', $template->name);
    }
}
