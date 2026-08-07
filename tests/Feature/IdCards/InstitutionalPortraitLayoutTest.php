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
 * Exercises the institutional-portrait layout end-to-end through the real
 * Renderer (substitution path), capturing the SVG handed to the driver with a
 * spy so we can assert every placeholder resolves and the new fields render.
 */
class InstitutionalPortraitLayoutTest extends TestCase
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
            'settings.defaults.org.tagline' => 'Estd. 2065 B.S. · Rolpa, Nepal',
        ]);
    }

    private function renderer(): Renderer
    {
        return new Renderer($this->spy, app(FilesystemFactory::class));
    }

    /** @param array<string,mixed> $overrides */
    private function makeTemplate(array $overrides = []): IdCardTemplate
    {
        return IdCardTemplate::factory()->create(array_merge([
            'preset_key' => 'institutional-portrait',
            'layout_key' => 'institutional-portrait',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'primary_color' => '#12284C',
            'secondary_color' => '#FBFAF6',
            'accent_color' => '#C9A24B',
        ], $overrides));
    }

    /** @param array<string,mixed> $payload */
    private function makeIssue(IdCardTemplate $template, array $payload = []): IdCardIssue
    {
        return IdCardIssue::factory()->for($template, 'template')->create(array_merge([
            'serial' => 'IDC-20260701-00007',
            'valid_from' => '2026-07-01',
            'valid_until' => '2027-06-30',
        ], $payload));
    }

    /** @return array<string,mixed> */
    private function samplePayload(): array
    {
        return [
            'name' => 'Naul Bahadur Gharti Magar',
            'name_ne' => 'नौल बहादुर घर्ति मगर',
            'member_code' => 'RSS-0336-00007',
            'membership_type' => 'General Member',
            'phone' => '+977 9800 000 000',
            'address' => 'Rolpa, Lumbini Province, Nepal',
        ];
    }

    public function test_preset_is_registered(): void
    {
        $presets = config('id-cards.presets');

        $this->assertArrayHasKey('institutional-portrait', $presets);
        $this->assertSame('Institutional Portrait', $presets['institutional-portrait']['name']);
        $this->assertTrue($presets['institutional-portrait']['has_back']);
        $this->assertSame(638, $presets['institutional-portrait']['width']);
        $this->assertSame(1012, $presets['institutional-portrait']['height']);
    }

    public function test_front_and_back_substitute_every_placeholder_with_no_leftovers(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());

        $this->assertCount(2, $this->spy->svgs, 'front + back should both render');

        foreach ($this->spy->svgs as $svg) {
            $this->assertDoesNotMatchRegularExpression(
                '/\{\{[a-z_]+\}\}/', $svg,
                'no unresolved {{placeholder}} may remain'
            );
        }
    }

    public function test_front_renders_new_fields_and_bs_dates(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $front = $this->spy->svgs[0];

        // English fields
        $this->assertStringContainsString('RSS-0336-00007', $front);
        $this->assertStringContainsString('General Member', $front);
        $this->assertStringContainsString('Rolpa, Lumbini Province, Nepal', $front);
        // Member name — English serif only (the Devanagari member name was
        // removed: no data source exists for name_ne).
        $this->assertStringContainsString('Naul Bahadur Gharti Magar', $front);
        $this->assertStringNotContainsString('नौल बहादुर घर्ति मगर', $front);
        // Org identity from Settings stays bilingual.
        $this->assertStringContainsString('Rolpali Sewa Samaj', $front);
        $this->assertStringContainsString('रोल्पाली सेवा समाज', $front);
        // BS (ASCII) dates primary + AD in parentheses
        $this->assertStringContainsString('2083-03-17', $front);   // issue  (2026-07-01)
        $this->assertStringContainsString('(2026-07-01)', $front);
        $this->assertStringContainsString('2084-03-16', $front);   // valid  (2027-06-30)
        $this->assertStringContainsString('(2027-06-30)', $front);
    }

    public function test_back_renders_verification_and_english_recap(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $back = $this->spy->svgs[1];

        $this->assertStringContainsString('Scan to Verify Membership', $back);
        $this->assertStringContainsString('CARD HOLDER', $back);
        $this->assertStringContainsString('MEMBER NO.', $back);

        // The verify URL is now carried ONLY by the QR — the "verify url pill"
        // (dark lozenge + padlock + printed URL at 11.5px) was removed: unreadable
        // at card scale, stale on a tenant domain change, never typed. The QR chip
        // grew to absorb the freed height; its data URI must still be embedded.
        $this->assertStringNotContainsString($issue->verificationUrl(), $back);
        $this->assertStringNotContainsString('/verify/id-card/', $back);
        $this->assertStringContainsString('data:image/', $back);

        // English-only back: the dropped Nepali scan subline must be absent
        $this->assertStringNotContainsString('प्रमाणिकरण', $back);
    }

    public function test_lifetime_and_missing_signatures_degrade_gracefully(): void
    {
        Storage::fake('private');
        // No signature FKs, no logo -> blank data-URIs, never broken placeholders.
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template, ['valid_until' => null]);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $front = $this->spy->svgs[0];

        $this->assertDoesNotMatchRegularExpression('/\{\{[a-z_]+\}\}/', $front);
        $this->assertStringContainsString('Lifetime', $front);
        // Empty AD parentheses must not leak when there is no valid_until.
        $this->assertStringNotContainsString('()', $front);
    }

    /**
     * Regression: the shared {{validity}} placeholder (rendered by the 6 legacy
     * layouts) must stay BLANK for a recipient with no expiry that is NOT flagged
     * lifetime — e.g. board/founding members (is_lifetime=false, valid_until=null).
     * It must never falsely print "Lifetime" on an official card.
     */
    public function test_shared_validity_stays_blank_for_missing_valid_until_without_lifetime_flag(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate([
            'preset_key' => 'horizontal-photo-left',
            'layout_key' => 'horizontal-photo-left',
        ]);
        $issue = $this->makeIssue($template, ['valid_until' => null]);

        // Board-member-style payload: explicitly not lifetime, no expiry date.
        $this->renderer()->render($template, $issue, [
            'name' => 'Board Person',
            'member_code' => 'BM-0001',
            'is_lifetime' => false,
        ]);
        $front = $this->spy->svgs[0];

        $this->assertStringNotContainsString('Lifetime', $front);
        // The {{validity}} slot renders as an empty <text> node.
        $this->assertMatchesRegularExpression('/data-field="validity"[^>]*><\/text>/', $front);
    }

    public function test_president_and_secretary_names_from_options_json_render(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate([
            'options_json' => ['president_name' => 'Krishna B. Pun', 'secretary_name' => 'Sita Gharti'],
        ]);
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $front = $this->spy->svgs[0];

        $this->assertStringContainsString('Krishna B. Pun', $front);
        $this->assertStringContainsString('Sita Gharti', $front);
    }
}
