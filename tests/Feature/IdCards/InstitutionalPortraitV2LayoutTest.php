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
 * Exercises the institutional-portrait-v2 layout end-to-end through the REAL
 * Renderer, capturing the SVG handed to the driver with a spy. Asserts:
 *   - every {{placeholder}} resolves on BOTH front and back (blank-if-absent),
 *   - the new field-slot tokens render from a full sample payload,
 *   - BS dates use the long-Nepali form, with the "गते" suffix on the official
 *     issue/expiry dates but NOT on the membership/join date.
 *
 * Payload here mirrors what IssueService produces once the per-tenant slot map
 * is resolved (position/citizenship/addresses/joined_bs already flattened in);
 * this test focuses on the Renderer's substitution + BS formatting.
 */
class InstitutionalPortraitV2LayoutTest extends TestCase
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

    private function makeTemplate(): IdCardTemplate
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
        ]);
    }

    private function makeIssue(IdCardTemplate $template): IdCardIssue
    {
        return IdCardIssue::factory()->for($template, 'template')->create([
            'serial' => 'IDC-20260701-0V200',
            'valid_from' => '2026-07-01',   // → BS 2083-03-17
            'valid_until' => '2027-06-30',  // → BS 2084-03-16
        ]);
    }

    /**
     * Full payload covering every field-slot token (as IssueService::
     * applyFieldSlotMap() would have flattened them), plus the fixed fields.
     *
     * The six configurable "member info" rows are GENERIC
     * `field_slot_N`/`field_slot_N_label` tokens (N=1..6) — front.svg no longer
     * hardcodes पद/स्था.ठेगाना/अ.ठेगाना/ना.प्र.नं/सदस्यता मिति/सम्पर्क नं as literal
     * label text; IssueService positionally aliases each labelled slot-map entry
     * onto one of these six generic pairs (see applyFieldSlotMap()'s docblock),
     * so ANY tenant-chosen field renders with ITS OWN label, not a hardcoded one.
     * The legacy named keys (position, permanent_address, …) are ALSO still
     * resolved onto the payload by applyFieldSlotMap() (kept here too, for
     * completeness/back-compat with any custom/legacy layout that still
     * references them directly) but institutional-portrait-v2's SVG no longer
     * draws them by name.
     *
     * @return array<string,mixed>
     */
    private function samplePayload(): array
    {
        return [
            'name' => 'Naul Bahadur Gharti Magar',
            'member_code' => 'RSS-0336-00007',
            // Generic row-slot tokens, in the same order the default slot map
            // (TenantIdCard::defaultFieldSlotMap()) declares them:
            'field_slot_1' => 'केन्द्रीय उप समिति सदस्य',       // position
            'field_slot_1_label' => 'पद',
            'field_slot_2' => 'रोल्पा, लुम्बिनी',                // permanent_address
            'field_slot_2_label' => 'स्था.ठेगाना',
            'field_slot_3' => 'काठमाडौं, बागमती',                // temporary_address
            'field_slot_3_label' => 'अ.ठेगाना',
            'field_slot_4' => '१२-३४-५६७८९',                    // citizenship_no
            'field_slot_4_label' => 'ना.प्र.नं',
            'field_slot_5' => '२०७८ साउन १५',                    // joined_bs — WITHOUT गते (IssueService |bs form)
            'field_slot_5_label' => 'सदस्यता मिति',
            'field_slot_6' => '+977 9800 000 000',              // contact_no
            'field_slot_6_label' => 'सम्पर्क नं',
            // Legacy named keys — still resolved by IssueService, harmless here
            // since the SVG no longer references them by name.
            'position' => 'केन्द्रीय उप समिति सदस्य',
            'permanent_address' => 'रोल्पा, लुम्बिनी',
            'temporary_address' => 'काठमाडौं, बागमती',
            'citizenship_no' => '१२-३४-५६७८९',
            'contact_no' => '+977 9800 000 000',
            'joined_bs' => '२०७८ साउन १५',
            // Branding literals (unaffected by the row-slot mechanism — no
            // label_ne on these three, so they're never aliased onto a row).
            'estd' => '२०७५',
            'reg_no_primary' => 'जि.प्र.का रोल्पा दर्ता नं ३२१/०७४/०७५',
            'reg_no_secondary' => 'स्था. २०७५',
        ];
    }

    public function test_preset_is_registered_and_selectable_with_long_bs(): void
    {
        $preset = config('id-cards.presets.institutional-portrait-v2');

        $this->assertNotNull($preset);
        $this->assertTrue($preset['selectable']);
        $this->assertTrue($preset['has_back']);
        $this->assertSame('long_ne', $preset['bs_date_style']);
    }

    public function test_front_and_back_resolve_every_placeholder(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());

        $this->assertCount(2, $this->spy->svgs, 'front + back should both render');

        foreach ($this->spy->svgs as $svg) {
            $this->assertDoesNotMatchRegularExpression(
                '/\{\{[a-z_]+\}\}/', $svg,
                'no unresolved {{placeholder}} may remain on either side'
            );
        }
    }

    public function test_front_renders_new_slot_tokens(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $front = $this->spy->svgs[0];

        $this->assertStringContainsString('Naul Bahadur Gharti Magar', $front);
        // NOTE: member_code is deliberately NOT on the front — the approved design
        // carries it on the BACK as "सदस्य नं" (asserted in
        // test_back_renders_verification_qr_and_member_code). The front shows only
        // the identity fields.
        $this->assertStringNotContainsString('{{member_code}}', $front);
        $this->assertStringContainsString('केन्द्रीय उप समिति सदस्य', $front); // field_slot_1 (position)
        $this->assertStringContainsString('रोल्पा, लुम्बिनी', $front);          // field_slot_2 (permanent_address)
        $this->assertStringContainsString('काठमाडौं, बागमती', $front);          // field_slot_3 (temporary_address)
        $this->assertStringContainsString('१२-३४-५६७८९', $front);              // field_slot_4 (citizenship_no)
        $this->assertStringContainsString('३२१/०७४/०७५', $front);              // reg_no_primary literal
        $this->assertStringContainsString('२०७५', $front);                     // estd literal
    }

    /**
     * The six configurable rows print WHATEVER label the tenant's slot map
     * assigned — not a hardcoded literal. This is what makes the field picker
     * genuinely dynamic: a tenant who binds a totally different field (or
     * gives one of these six a different label_ne) sees THEIR label on the
     * card, not "पद"/"स्था.ठेगाना"/etc. baked into the layout.
     */
    public function test_front_renders_the_slot_maps_own_labels_not_hardcoded_text(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $front = $this->spy->svgs[0];

        foreach (['पद', 'स्था.ठेगाना', 'अ.ठेगाना', 'ना.प्र.नं', 'सदस्यता मिति', 'सम्पर्क नं'] as $label) {
            $this->assertStringContainsString($label, $front, "row label \"{$label}\" must render from the slot map's own label_ne");
        }
    }

    public function test_bs_dates_use_long_form_with_gate_only_on_issue_and_expiry(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $front = $this->spy->svgs[0];

        // Official issue/expiry dates carry गते (v2 is BS-only — no AD row).
        $this->assertStringContainsString('२०८३ असार १७ गते', $front);  // issue  (2026-07-01 → BS 2083-03-17)
        $this->assertStringContainsString('२०८४ असार १६ गते', $front);  // valid  (2027-06-30 → BS 2084-03-16)

        // Membership/join date renders WITHOUT गते.
        $this->assertStringContainsString('२०७८ साउन १५', $front);
        $this->assertStringNotContainsString('२०७८ साउन १५ गते', $front);
    }

    /**
     * Fiscal-year validity: when the membership term ends on the Nepali FY end
     * (Ashadh month-end — where RenewalAnchor::POLICY_ASHADH_END lands every
     * term_end), the card must print "‹year› असार मसान्त" rather than a literal
     * "असार ३२ गते" — Ashadh is 31 or 32 days depending on the BS year, so the
     * month-end label is the FY-correct, day-count-stable form. This locks the
     * Renderer ↔ FiscalYearValidity wiring.
     */
    public function test_ashadh_month_end_expiry_renders_as_masanta(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'serial' => 'IDC-20260701-0V201',
            'valid_from' => '2026-07-01',
            'valid_until' => '2027-07-16',  // Ashadh month-end → BS 2084 असार मसान्त
        ]);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $front = $this->spy->svgs[0];

        $this->assertStringContainsString('२०८४ असार मसान्त', $front);
        $this->assertStringNotContainsString('२०८४ असार ३२ गते', $front);
    }

    public function test_back_renders_verification_qr_and_member_code(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $back = $this->spy->svgs[1];

        // The verify URL is now carried ONLY by the QR — the two printed URL lines
        // (under the scan caption and under the return-if-found address) were
        // removed: unreadable at card scale, stale on a tenant domain change, never
        // typed. The QR data URI must still be embedded.
        $this->assertStringNotContainsString($issue->verificationUrl(), $back);
        $this->assertStringNotContainsString('/verify/id-card/', $back);
        $this->assertStringContainsString('data:image/', $back);

        $this->assertStringContainsString('RSS-0336-00007', $back);
        $this->assertDoesNotMatchRegularExpression('/\{\{[a-z_]+\}\}/', $back);
    }
}
