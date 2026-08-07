<?php

namespace Tests\Feature\IdCards;

use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\Rendering\IdCardRendererDriver;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The president/approver name + "प्रमाणित गर्ने" (Certified by) label on
 * institutional-portrait-v2's front — drives the REAL production Renderer
 * (not a Livewire fragment test; see CLAUDE.md's Livewire full-page testing
 * gotcha) to prove:
 *
 *   1. the "प्रमाणित गर्ने" label is STATIC markup — always present regardless
 *      of whether a name is configured;
 *   2. the name renders when IdCardTemplate.options_json['president_name'] is
 *      set (the superadmin UI's write target, added by this task);
 *   3. the name is blank (no leftover `{{president_name}}` token) when unset —
 *      the Renderer's blank-if-absent guarantee, unchanged by this task;
 *   4. options_json['president_name'] wins over the Settings::get
 *      ('org.president_name') fallback when both are present — this is the
 *      FIRST-checked source per Renderer::substitute() (app/Services/IdCards/
 *      Renderer.php:217), and it is the ONLY path the new UI writes to.
 *
 * The signature IMAGE itself (already-shipped feature) is out of scope here;
 * see InstitutionalPortraitV2LayoutTest for the broader placeholder contract.
 */
class InstitutionalPortraitV2PresidentNameTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{svgs: array<int,string>} */
    private object $spy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->spy = new class implements IdCardRendererDriver
        {
            /** @var array<int,string> */
            public array $svgs = [];

            public function render(string $svg, array $options = []): string
            {
                $this->svgs[] = $svg;

                return "\x89PNG\r\n\x1a\n";
            }
        };

        config([
            'settings.defaults.org.name_en' => 'Rolpali Sewa Samaj',
            'settings.defaults.org.name_ne' => 'रोल्पाली सेवा समाज',
        ]);
    }

    private function renderer(): Renderer
    {
        return new Renderer($this->spy, app(FilesystemFactory::class));
    }

    private function makeTemplate(?array $optionsJson = null): IdCardTemplate
    {
        return IdCardTemplate::factory()->create([
            'preset_key' => 'institutional-portrait-v2',
            'layout_key' => 'institutional-portrait-v2',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'primary_color' => '#12284C',
            'secondary_color' => '#C9A24B',
            'accent_color' => '#B01E28',
            'options_json' => $optionsJson,
        ]);
    }

    private function makeIssue(IdCardTemplate $template): IdCardIssue
    {
        return IdCardIssue::factory()->for($template, 'template')->create([
            'serial' => 'IDC-20260701-0P100',
            'valid_from' => '2026-07-01',
            'valid_until' => '2027-06-30',
        ]);
    }

    public function test_label_and_name_render_when_president_name_is_set(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate(['president_name' => 'Ram Bahadur Thapa']);
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, ['name' => 'Naul Bahadur Gharti Magar']);
        $front = $this->spy->svgs[0];

        $this->assertStringContainsString('प्रमाणित गर्ने', $front, 'the "Certified by" label must always be present');
        $this->assertStringContainsString('Ram Bahadur Thapa', $front);
        $this->assertStringNotContainsString('{{president_name}}', $front, 'no unresolved token may leak onto the card');
    }

    public function test_label_present_but_name_blank_when_president_name_is_unset(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate(null);
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, ['name' => 'Naul Bahadur Gharti Magar']);
        $front = $this->spy->svgs[0];

        $this->assertStringContainsString('प्रमाणित गर्ने', $front, 'the "Certified by" label must always be present, even blank');
        $this->assertStringNotContainsString('{{president_name}}', $front, 'blank-if-absent: never leak the literal token');
    }

    public function test_options_json_president_name_wins_over_settings_fallback(): void
    {
        Storage::fake('private');

        // A stale/org-wide Settings fallback value that the new UI never
        // writes to and must never take precedence over an explicit
        // per-template options_json value.
        config(['settings.defaults.org.president_name' => 'Old Fallback President']);

        $template = $this->makeTemplate(['president_name' => 'New Options Json President']);
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, ['name' => 'Naul Bahadur Gharti Magar']);
        $front = $this->spy->svgs[0];

        $this->assertStringContainsString('New Options Json President', $front);
        $this->assertStringNotContainsString('Old Fallback President', $front);
    }

    public function test_settings_fallback_still_used_when_options_json_has_no_president_name(): void
    {
        Storage::fake('private');

        config(['settings.defaults.org.president_name' => 'Fallback Only President']);

        $template = $this->makeTemplate(null);
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, ['name' => 'Naul Bahadur Gharti Magar']);
        $front = $this->spy->svgs[0];

        // The Settings fallback is untouched by this task — still resolves
        // when no per-template value exists.
        $this->assertStringContainsString('Fallback Only President', $front);
    }
}
