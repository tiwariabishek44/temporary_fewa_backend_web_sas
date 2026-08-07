<?php

namespace Tests\Feature\IdCards;

use App\Livewire\Superadmin\Tenants\TenantIdCard;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\Rendering\IdCardRendererDriver;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Exercises the bespoke `ncda-portrait` layout end-to-end through the REAL Renderer,
 * capturing the SVG handed to the driver with a spy. It is a "different design, same
 * process" fork of institutional-portrait-v2, so it inherits the SAME field-slot +
 * text-fit + long-BS engine and this test mirrors InstitutionalPortraitV2LayoutTest.
 *
 * The layout is a pixel-fidelity reproduction of the PHYSICAL NCDA member card
 * (see temp-assets/ncda-idcard-mocks): motto top line, red caduceus + swapped
 * header colours (English org name NAVY, Nepali org name RED), a red-outlined
 * परिचय पत्र title box, a two-line firm block and six member rows on the front;
 * straight two-tone edge bars (top+bottom), INSTRUCTIONS, a square QR and the
 * compact Devanagari SLASH expiry (समाप्ती मिति : २०८४/०१/०१) on the back.
 *
 * Asserts:
 *   - the preset is registered, selectable and opts into the SLASH-BS date style,
 *   - every {{placeholder}} resolves on BOTH front and back (no leftover {{...}}),
 *   - the six configurable field-slot rows (+ their slot-map labels), the dedicated
 *     firm row, the motto and the "- २०७६" branch literal render on the front,
 *   - the wavy swoosh header/footer is GONE (no bezier path) on both faces,
 *   - the back carries the QR (as a data URI), the slash-BS समाप्ती मिति expiry, NEVER
 *     the human-readable verification URL, and NO LONGER the सदस्य नं / member-code line,
 *   - the NCDA default field-slot map is wired (six labelled rows + the firm tokens).
 *
 * The payload here mirrors what IssueService::applyFieldSlotMap() produces once the
 * per-tenant slot map is resolved (field_slot_N / firm_name / firm_address flattened in);
 * this test focuses on the Renderer's substitution + BS formatting.
 */
class NcdaPortraitLayoutTest extends TestCase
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
            'settings.defaults.org.name_en' => 'Nepal Chemists & Druggists Association',
            'settings.defaults.org.name_ne' => 'नेपाल औषधी व्यवसायी संघ',
        ]);
    }

    private function renderer(): Renderer
    {
        return new Renderer($this->spy, app(FilesystemFactory::class));
    }

    private function makeTemplate(): IdCardTemplate
    {
        return IdCardTemplate::factory()->create([
            'preset_key' => 'ncda-portrait',
            'layout_key' => 'ncda-portrait',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'primary_color' => '#023B82',
            'secondary_color' => '#9BDBF7',
            'accent_color' => '#EE1B22',
        ]);
    }

    private function makeIssue(IdCardTemplate $template): IdCardIssue
    {
        return IdCardIssue::factory()->for($template, 'template')->create([
            'serial' => 'IDC-20260701-NCDA0',
            'valid_from' => '2026-07-01',   // → BS 2083-03-17
            'valid_until' => '2027-06-30',  // → BS 2084-03-16 (not a fiscal-year end)
        ]);
    }

    /**
     * Full payload covering the six field-slot pairs + the firm row (as
     * IssueService::applyFieldSlotMap() would have flattened them), plus the fixed
     * name / member_code / estd. Values echo the physical NCDA परिचय पत्र sample.
     *
     * @return array<string,mixed>
     */
    private function samplePayload(): array
    {
        return [
            'name' => 'शिव प्रसाद पन्त',
            'member_code' => 'NCDA-KDB-1511',
            // Dedicated firm row (no label — drawn on its own line, hidden if both blank).
            'firm_name' => 'एस.पि. फर्मा',
            'firm_address' => 'स्वयम्भु, काठमाडौं',
            // Six configurable rows, in NCDA default-slot-map order.
            'field_slot_1' => '2327',
            'field_slot_1_label' => 'नागरिकता नं.',
            'field_slot_2' => '3925/230616 23',
            'field_slot_2_label' => 'औ.व्य.वि. द.नं.',
            'field_slot_3' => 'KDB/1511/R',
            'field_slot_3_label' => 'ने.औ.व्य.संघ स. नं.',
            'field_slot_4' => '9841399187',
            'field_slot_4_label' => 'सम्पर्क नं.',
            'field_slot_5' => 'O+ve',
            'field_slot_5_label' => 'रक्त समूह',
            'field_slot_6' => 'खुद्रा',
            'field_slot_6_label' => 'कारोबार किसिम',
            // Branding literal (no label_ne on the slot map ⇒ plain token).
            'estd' => '२०७६',
        ];
    }

    /**
     * The SAME card, filled with LATIN member data.
     *
     * Every other payload in this file — and in the preview harness — is pure
     * Devanagari, which is exactly why nothing caught that four of this layout's
     * text nodes declared `font-family="Noto Serif Devanagari, serif"` with no
     * Latin serif in the stack. Members with Latin names, and firms registered
     * under Latin names, are ordinary here; so is a lifetime card, whose
     * {{valid_bs}} resolves to the ASCII literal "Lifetime"
     * (Renderer::substitute()).
     *
     * @return array<string,mixed>
     */
    private function latinSamplePayload(): array
    {
        return array_merge($this->samplePayload(), [
            'name' => 'Shiva Prasad Pant',
            'firm_name' => 'S.P. Pharma Suppliers',
            'firm_address' => 'Swayambhu, Kathmandu',
        ]);
    }

    public function test_preset_is_registered_and_selectable_with_slash_bs(): void
    {
        $preset = config('id-cards.presets.ncda-portrait');

        $this->assertNotNull($preset);
        $this->assertTrue($preset['selectable']);
        $this->assertTrue($preset['has_back']);
        // The physical card prints समाप्ती मिति as a compact Devanagari slash date.
        $this->assertSame('slash_ne', $preset['bs_date_style']);
        $this->assertSame(638, $preset['width']);
        $this->assertSame(1012, $preset['height']);
        // Measured-off-scan colours.
        $this->assertSame('#023B82', $preset['colors']['primary']);
        $this->assertSame('#9BDBF7', $preset['colors']['secondary']);
        $this->assertSame('#EE1B22', $preset['colors']['accent']);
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
                '/\{\{[a-z_0-9]+\}\}/', $svg,
                'no unresolved {{placeholder}} may remain on either side'
            );
        }
    }

    public function test_front_renders_slot_rows_firm_and_name(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $front = $this->spy->svgs[0];

        // Fixed name row (centred, no label).
        $this->assertStringContainsString('शिव प्रसाद पन्त', $front);

        // Dedicated firm row — name (accent) + address (navy).
        $this->assertStringContainsString('एस.पि. फर्मा', $front);
        $this->assertStringContainsString('स्वयम्भु, काठमाडौं', $front);

        // The six configurable rows print WHATEVER label the slot map assigned —
        // the "…नं." rows carry the scan's trailing full-stop; the last two do not.
        foreach (['नागरिकता नं.', 'औ.व्य.वि. द.नं.', 'ने.औ.व्य.संघ स. नं.', 'सम्पर्क नं.', 'रक्त समूह', 'कारोबार किसिम'] as $label) {
            $this->assertStringContainsString($label, $front, "row label \"{$label}\" must render from the slot map's own label_ne");
        }

        // …and their values.
        foreach (['2327', '3925/230616 23', 'KDB/1511/R', '9841399187', 'O+ve', 'खुद्रा'] as $value) {
            $this->assertStringContainsString($value, $front, "row value \"{$value}\" must render");
        }

        // Motto top line + title box + branch header literal (candrabindu spelling,
        // with the "- २०७६" established-year suffix baked in as a literal).
        $this->assertStringContainsString('औषधीको सदुपयोग गरौं', $front);
        $this->assertStringContainsString('परिचय पत्र', $front);
        $this->assertStringContainsString('काठमाडौँ जिल्ला शाखा - २०७६', $front);
        $this->assertStringContainsString('खुसिबु, काठमाडौं', $front);
        $this->assertStringContainsString('२०७६', $front); // year, now in the branch literal

        // The stylised wavy red->navy swoosh header/footer is GONE — replaced by the
        // straight two-tone edge bars (red-left / cyan-gap / navy-right) the physical
        // card carries at the TOP and BOTTOM of the front too, same as the back. A
        // bottom bar at y=952 is present; no bezier swoosh command survives.
        $this->assertStringNotContainsString('Q159', $front);
        $this->assertStringContainsString('y="952"', $front);

        // member_code / member number is NOT on the front (it lives on the six rows'
        // ने.औ.व्य.संघ स. नं value instead), and no raw token may leak.
        $this->assertStringNotContainsString('NCDA-KDB-1511', $front);
        $this->assertStringNotContainsString('{{member_code}}', $front);
    }

    public function test_back_renders_qr_slash_expiry_and_drops_member_code(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->samplePayload());
        $back = $this->spy->svgs[1];

        // Instructions + return block literals — original spellings preserved verbatim.
        $this->assertStringContainsString('INSTRUCTIONS', $back);
        $this->assertStringContainsString('not transferrable', $back);
        $this->assertStringContainsString('misused in anyway', $back);
        $this->assertStringContainsString('If found, please return to:', $back);
        $this->assertStringContainsString('Kathmandu District Branch', $back);
        $this->assertStringContainsString('ncdaktm2076@gmail.com', $back);

        // The QR is the ONLY verification affordance — the human-readable verify URL
        // must never reach the back (token, comment or leftover attribute).
        $this->assertStringNotContainsString($issue->verificationUrl(), $back);
        $this->assertStringNotContainsString('/verify/id-card/', $back);
        $this->assertStringContainsString('data:image/', $back);

        // Expiry renders in the compact Devanagari SLASH form (समाप्ती मिति : YYYY/MM/DD),
        // NOT the long "२०८४ असार १६ गते" form. valid_until 2027-06-30 → BS 2084-03-16.
        $this->assertStringContainsString('समाप्ती मिति', $back);
        $this->assertStringContainsString('२०८४/०३/१६', $back);
        $this->assertStringNotContainsString('असार', $back);

        // The सदस्य नं / member-code line was removed — it is NOT on the physical card
        // (the membership number is already carried on the front's six rows).
        $this->assertStringNotContainsString('सदस्य नं', $back);
        $this->assertStringNotContainsString('NCDA-KDB-1511', $back);

        // Straight two-tone edge bar at the bottom (the wavy swoosh footer is gone).
        // The BACK's bars are shallower than the front's on the physical card
        // (36 px top / 48 px bottom vs 60), so the bottom bar starts at y=964, not 952.
        $this->assertStringContainsString('y="964"', $back);
        $this->assertStringNotContainsString('Q159', $back);

        $this->assertDoesNotMatchRegularExpression('/\{\{[a-z_0-9]+\}\}/', $back);
    }

    // ─────────────────────────────────────────────────────────────
    // Scan-fidelity facts (2026-07-23 calibration pass)
    //
    // These assert against the SOURCE svg, not the substituted output, because
    // they are statements about the layout's own markup (tokens, geometry,
    // spacing) that must survive re-colouring for any tenant.
    // ─────────────────────────────────────────────────────────────

    private function frontSource(): string
    {
        return (string) file_get_contents(
            resource_path('idcards/layouts/ncda-portrait/front.svg')
        );
    }

    private function backSource(): string
    {
        return (string) file_get_contents(
            resource_path('idcards/layouts/ncda-portrait/back.svg')
        );
    }

    /**
     * The परिचय पत्र chip sits on a FULL-BLEED red bar that fades out at both card
     * edges — it is not a lone pill floating on plain cyan. The fade must come from
     * stop-OPACITY on a gradient whose stop-colour is the tenant's {{accent}}, so the
     * bar re-colours with the tenant instead of baking in NCDA red.
     */
    public function test_front_chip_sits_on_a_full_bleed_tokenised_accent_bar(): void
    {
        $front = $this->frontSource();

        $this->assertMatchesRegularExpression(
            '/<linearGradient\s+id="chipBar"/',
            $front,
            'the chip bar gradient is missing — the chip must not float on plain cyan'
        );

        // Every stop is the accent TOKEN; the ramp lives in stop-opacity.
        preg_match('/<linearGradient\s+id="chipBar".*?<\/linearGradient>/s', $front, $grad);
        $this->assertNotEmpty($grad, 'chipBar gradient block not found');
        $this->assertSame(
            4,
            substr_count($grad[0], 'stop-color="{{accent}}"'),
            'all four chipBar stops must use the {{accent}} token — never a hardcoded hex'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/stop-color="#/',
            $grad[0],
            'chipBar must not hardcode a colour; the tenant accent drives it'
        );
        foreach (['stop-opacity="0.11"', 'stop-opacity="1"'] as $stop) {
            $this->assertStringContainsString($stop, $grad[0]);
        }

        // …painted full width, behind the chip (document order: bar, then chip, then text).
        $barPos = strpos($front, '<rect x="0" y="228" width="638" height="50" fill="url(#chipBar)"/>');
        $this->assertNotFalse($barPos, 'the chip bar must span the whole card width at y=228');
        // Match the DRAWN chip node, not the string's first appearance (it is also
        // named in the gradient's explanatory comment, up in <defs>).
        $this->assertSame(
            1,
            preg_match('/<text\b[^>]*>परिचय पत्र<\/text>/u', $front, $chip, PREG_OFFSET_CAPTURE),
            'the परिचय पत्र chip text node is missing'
        );
        $this->assertLessThan($chip[0][1], $barPos, 'the bar must be painted BEFORE the chip');
    }

    /**
     * The photo starts essentially straight under the chip bar on the physical card
     * (~0.5 mm), not after 4 mm of dead cyan.
     */
    public function test_front_photo_starts_just_below_the_chip_bar(): void
    {
        $front = $this->frontSource();

        preg_match('/<rect x="0" y="(\d+)" width="638" height="(\d+)" fill="url\(#chipBar\)"\/>/', $front, $bar);
        $this->assertNotEmpty($bar, 'chip bar rect not found');
        $barBottom = (int) $bar[1] + (int) $bar[2];

        preg_match('/<clipPath id="photoClip"><rect x="\d+" y="(\d+)"/', $front, $photo);
        $this->assertNotEmpty($photo, 'photo clip rect not found');
        $gap = (int) $photo[1] - $barBottom;

        $this->assertGreaterThanOrEqual(0, $gap, 'the photo must not overlap the chip bar');
        $this->assertLessThanOrEqual(
            18, // 18 px ≈ 1.5 mm at 11.82 px/mm
            $gap,
            "the chip→photo gap is {$gap} px; the physical card leaves ~6 px (0.5 mm)"
        );
    }

    /**
     * There is NO light capsule behind the member name — the card sets it as plain
     * centred navy type straight on the body. Asserted geometrically (any wide, short
     * rect sitting in the name band) rather than by matching one literal attribute, so
     * re-adding the capsule in a different shape still fails.
     */
    public function test_front_has_no_capsule_behind_the_member_name(): void
    {
        $front = $this->frontSource();

        preg_match('/<text[^>]*y="(\d+)"[^>]*>\{\{name\}\}<\/text>/', $front, $nameNode);
        $this->assertNotEmpty($nameNode, '{{name}} text node not found');
        $nameY = (int) $nameNode[1];

        preg_match_all('/<rect\b[^>]*>/', $front, $rects);
        foreach ($rects[0] as $rect) {
            if (! preg_match('/\by="(-?[\d.]+)"/', $rect, $y)
                || ! preg_match('/\bwidth="([\d.]+)"/', $rect, $w)
                || ! preg_match('/\bheight="([\d.]+)"/', $rect, $h)) {
                continue;
            }
            $top = (float) $y[1];
            $bottom = $top + (float) $h[1];
            $inNameBand = $bottom > $nameY - 45 && $top < $nameY + 12;

            $this->assertFalse(
                $inNameBand && (float) $w[1] > 250 && (float) $h[1] < 60,
                "a wide short rect ({$w[1]}x{$h[1]} at y={$y[1]}) sits behind {{name}} — the ".
                'capsule was removed on purpose; the reference card has plain type there.'
            );
        }
    }

    /**
     * Both firm lines are RED and bold on the physical card. The address used to
     * render navy, which is the one colour it is definitely not.
     */
    public function test_front_firm_block_is_entirely_accent_and_bold(): void
    {
        preg_match(
            '/<g data-field="firm_name,firm_address">(.*?)<\/g>/s',
            $this->frontSource(),
            $block
        );
        $this->assertNotEmpty($block, 'firm block group not found');

        $this->assertSame(2, substr_count($block[1], '<text'), 'firm block is two lines');
        $this->assertSame(
            2,
            substr_count($block[1], 'fill="{{accent}}"'),
            'BOTH firm lines must be {{accent}} — the address is not navy on the card'
        );
        $this->assertStringNotContainsString(
            'fill="{{primary}}"',
            $block[1],
            'the firm address must no longer render in {{primary}} navy'
        );
        $this->assertSame(2, substr_count($block[1], 'font-weight="bold"'), 'both firm lines are bold');
    }

    /**
     * The firm block is the ONE place on this card sized by the scan's ink HEIGHT
     * instead of its ink width.
     *
     * Every other line was solved by matching rendered ink WIDTH to the scan. For a
     * two-line block wedged between the member name and the six-row ladder that is
     * the wrong control: width says nothing about how far a Devanagari line's matras
     * reach above its headline or its ु / comma below the baseline, and those
     * extremes are what had this block touching its neighbours — one single pixel of
     * clear card above the address line and one below it. Re-solved against the
     * scan's ink box height (soft red coverage, ink = coverage >= 0.35, identical
     * window on both images):
     *
     *     firm name     scan 622..657 = 36 px   34.8 px type rendered 37 px  -> 33.9
     *     firm address  scan 662..688 = 27 px   26.0 px type rendered 31 px  -> 22.6
     *
     * The bands below are deliberately tight enough that the WIDTH-solved sizes
     * (34.8 / 26.0) fail: this test exists to stop a future "recalibrate everything
     * by width" pass from silently putting the collision back.
     *
     * @see tools/idcard-preview/collisions.mjs — measures the real ink boxes and fails on contact
     */
    public function test_front_firm_block_is_sized_by_ink_height_not_ink_width(): void
    {
        preg_match(
            '/<g data-field="firm_name,firm_address">(.*?)<\/g>/s',
            $this->frontSource(),
            $block
        );
        $this->assertNotEmpty($block, 'firm block group not found');

        preg_match_all('/<text[^>]*\by="([\d.]+)"[^>]*font-size="([\d.]+)"/', $block[1], $lines);
        $this->assertCount(2, $lines[1], 'firm block is two leaf text lines');

        [$nameY, $addressY] = array_map('floatval', $lines[1]);
        [$nameSize, $addressSize] = array_map('floatval', $lines[2]);

        $this->assertGreaterThanOrEqual(33.0, $nameSize);
        $this->assertLessThan(
            34.5, $nameSize,
            'the firm NAME is back at (or above) its width-solved 34.8 px — it must be solved against the scan ink HEIGHT'
        );

        $this->assertGreaterThanOrEqual(21.5, $addressSize);
        $this->assertLessThan(
            24.0, $addressSize,
            'the firm ADDRESS is back at (or near) its width-solved 26 px; the scan gives that line a 27 px ink box, not 31'
        );

        $this->assertLessThan(
            $nameSize, $addressSize,
            'the card sets the firm address smaller than the firm name'
        );

        // Leading has to carry the taller line's descent plus the shorter line's
        // ascent, so it is asserted against the SIZES rather than as a bare number.
        $leading = $addressY - $nameY;
        $this->assertGreaterThanOrEqual(
            0.20 * $nameSize + 0.94 * $addressSize,
            $leading,
            "only {$leading} px between the firm baselines — the two lines' ink would touch"
        );
    }

    /**
     * The six detail rows print 1% under the scan-solved size, at the owner's
     * instruction — and only that. Pitch, columns, colour, weight and the label
     * trailing dots are asserted elsewhere and are unchanged.
     *
     * Pinned as an exact value because it IS an exact instruction: one percent off
     * 30.5, i.e. 30.2 after the layout's one-decimal rounding. A range would let the
     * next pass drift the rows without anyone noticing.
     */
    public function test_front_member_rows_print_one_percent_under_the_scan_solved_size(): void
    {
        preg_match(
            '/<g font-family="[^"]*" font-size="([\d.]+)">\s*<g data-field="field_slot_1">/',
            $this->frontSource(),
            $rows
        );
        $this->assertNotEmpty($rows, 'member-row group font-size not found');

        $this->assertSame(
            round(30.5 * 0.99, 1),
            (float) $rows[1],
            'member rows must render at exactly 1% under the scan-solved 30.5 px'
        );
    }

    /**
     * The two org names collided.
     *
     * At the sizes the owner approved, the Devanagari name's ि/ी/ौ matras rise far
     * higher above its headline than the card's own condensed face puts them —
     * straight through the English name's descenders. Measured on the real render:
     * 29 shared ink pixels across y 119..127. Neither size was touched; the lines
     * were MOVED apart (English up 7, Devanagari and the branch line down 4).
     *
     * The authoritative proof is the ink-box check in the preview harness, which is
     * the only thing here that can actually rasterise text. This test pins the
     * BASELINE LADDER that fix produced so a later nudge cannot quietly undo it.
     *
     * @see tools/idcard-preview/collisions.mjs
     */
    public function test_front_org_name_lines_clear_each_other(): void
    {
        $front = $this->frontSource();

        preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>\{\{org_name\}\}<\/text>/', $front, $en);
        preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>\{\{org_name_ne\}\}<\/text>/', $front, $ne);
        preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>काठमाडौँ जिल्ला शाखा/u', $front, $branch);

        $this->assertNotEmpty($en, 'front {{org_name}} node not found');
        $this->assertNotEmpty($ne, 'front {{org_name_ne}} node not found');
        $this->assertNotEmpty($branch, 'front branch line not found');

        $this->assertLessThanOrEqual(
            116.0, (float) $en[1],
            'the English org name is back at the baseline where its descenders ran into the Devanagari name'
        );
        $this->assertGreaterThanOrEqual(
            50.0, (float) $ne[1] - (float) $en[1],
            'the two org names are too close: their ink overlapped at 40.5 px of separation'
        );
        $this->assertGreaterThanOrEqual(
            25.0, (float) $branch[1] - (float) $ne[1],
            'the branch line has moved back into the Devanagari org name'
        );
    }

    /**
     * The same clash exists on the back's return-to lockup, where the bounding boxes
     * overlapped by three rows (their ink cleared by 4 px). Fixed the same way — the
     * English line moved up 6 — and pinned the same way.
     */
    public function test_back_org_name_lines_clear_each_other(): void
    {
        $back = $this->backSource();

        preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>\{\{org_name\}\}<\/text>/', $back, $en);
        preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>\{\{org_name_ne\}\}<\/text>/', $back, $ne);
        $this->assertNotEmpty($en, 'back {{org_name}} node not found');
        $this->assertNotEmpty($ne, 'back {{org_name_ne}} node not found');

        $this->assertGreaterThanOrEqual(
            50.0, (float) $ne[1] - (float) $en[1],
            "the back's org lockup lines are back inside each other's boxes"
        );
    }

    /**
     * No text may run into an edge bar on either face.
     *
     * Coarse but genuinely load-bearing: the bar rectangles are read OUT OF THE SVG
     * rather than hardcoded, so moving a bar moves the requirement with it, and each
     * text node is checked as a band (baseline minus its own size .. baseline) rather
     * than as a point, so growing a line's type is caught as well as moving it.
     *
     * The परिचय पत्र chip legend is exempt on the front for the obvious reason: the
     * chip bar is the thing it is printed on.
     *
     * @see tools/idcard-preview/collisions.mjs — the exact, ink-level version of this
     */
    public function test_no_text_band_runs_into_an_edge_bar(): void
    {
        $sizes = config('id-cards.presets.ncda-portrait.text_fit');

        foreach (['front' => $this->frontSource(), 'back' => $this->backSource()] as $side => $svg) {
            $svg = preg_replace('/<!--.*?-->/s', '', $svg);

            preg_match_all('/<rect x="0" y="(\d+)" width="98" height="(\d+)"/', $svg, $bars, PREG_SET_ORDER);
            $this->assertCount(2, $bars, "{$side}: expected a top and a bottom edge bar");

            $topBarBottom = (int) $bars[0][1] + (int) $bars[0][2];
            $bottomBarTop = (int) $bars[1][1];

            // group-inherited size (the front's row ladder, the back's bullet list)
            preg_match('/<g font-family="[^"]*" font-size="([\d.]+)"/', $svg, $groupSize);
            $inherited = isset($groupSize[1]) ? (float) $groupSize[1] : 16.0;

            preg_match_all('/<text\b([^>]*)>/', $svg, $nodes);
            foreach ($nodes[1] as $attrs) {
                if (! preg_match('/\by="([\d.]+)"/', $attrs, $y)) {
                    continue;
                }
                $baseline = (float) $y[1];

                if (preg_match('/font-size="\{\{(\w+?)_size\}\}"/', $attrs, $token)) {
                    $size = (float) ($sizes[$token[1]]['base'] ?? $inherited);
                } elseif (preg_match('/font-size="([\d.]+)"/', $attrs, $s)) {
                    $size = (float) $s[1];
                } else {
                    $size = $inherited;
                }

                // the chip legend is printed ON the chip bar, which is not an edge bar
                if ($side === 'front' && abs($baseline - 266.0) < 1.0) {
                    continue;
                }

                $this->assertGreaterThanOrEqual(
                    $topBarBottom, $baseline - $size,
                    "{$side}: a text band starting at ".($baseline - $size)." runs into the top edge bar (ends {$topBarBottom})"
                );
                $this->assertLessThanOrEqual(
                    $bottomBarTop, $baseline,
                    "{$side}: a text baseline at {$baseline} sits inside the bottom edge bar (starts {$bottomBarTop})"
                );
            }
        }
    }

    /**
     * The six member rows sit on an even 45 px (3.81 mm) ladder — the pitch measured
     * off the scan's six shirorekha rows. Renderer::redistributeFieldRows() also needs
     * every row baseline to be an INTEGER (its matcher is `y="(\d+)"`), so a decimal
     * baseline would silently disable the even re-spacing of partially-filled cards.
     */
    public function test_front_member_rows_use_the_measured_45px_pitch(): void
    {
        preg_match_all(
            '/<g data-field="field_slot_\d+">\s*<text[^>]*\by="([\d.]+)"/',
            $this->frontSource(),
            $rows
        );

        $this->assertCount(6, $rows[1], 'six member rows expected');

        foreach ($rows[1] as $y) {
            $this->assertMatchesRegularExpression(
                '/^\d+$/', $y,
                "row baseline {$y} is not an integer — redistributeFieldRows() would skip the row"
            );
        }

        $ys = array_map('intval', $rows[1]);
        for ($i = 1; $i < count($ys); $i++) {
            $this->assertSame(
                45,
                $ys[$i] - $ys[$i - 1],
                'member-row pitch must be the measured 45 px on every gap'
            );
        }

        // …and the last row must still clear the bottom edge bar (which starts at y=952).
        $gap = 952 - (int) end($ys);
        $this->assertGreaterThanOrEqual(
            8,
            $gap,
            "the last member row's baseline leaves only {$gap} px before the bottom edge bar"
        );
    }

    /**
     * The org lockup is the SAME size on both faces of the physical card, and both
     * sizes are resolved through TextFitter (never hardcoded in the SVG).
     */
    public function test_org_lockup_sizes_match_front_to_back(): void
    {
        $fit = config('id-cards.presets.ncda-portrait.text_fit');

        $this->assertSame($fit['org_name']['base'], $fit['org_name_back']['base']);
        $this->assertSame($fit['org_name_ne']['base'], $fit['org_name_ne_back']['base']);

        // Sized up substantially from the pre-calibration base (16) — the card read far
        // too small before. Guards against a silent revert.
        $this->assertGreaterThan(20, $fit['org_name']['base']);

        // The Devanagari base needs a FLOOR as well as the clearance ceiling, and it
        // needs its own one. The two relative assertions below (bigger than the
        // English name, bigger than the 23.8 px branch line) are a CEILING-side
        // shape check only: a base of 24 satisfies both of them, and 24 is the
        // "card reads far too small" bug this calibration pass exists to fix. That
        // is not hypothetical — this branch briefly ran the line at 29 to buy
        // hairline clearance (292 px of ink against the card's 468) before the
        // clearance was bought with vertical room instead and the size came back to
        // 45. Only an absolute floor can tell those two apart, so it is restored
        // here: the ceiling is enforced by
        // test_org_lockup_lines_clear_the_hairline_rule and
        // test_front_header_stack_fits_between_the_motto_and_the_chip_bar, this is
        // the matching floor, and together they pin the size from both sides.
        $this->assertGreaterThan(
            40,
            $fit['org_name_ne']['base'],
            'the Devanagari org name has collapsed back toward a caption — the physical card '.
            'sets this line at ~468 px of ink and anything under ~40 px of type cannot reach it'
        );

        // …and it stays the dominant type size in the header lockup, above the
        // English name and above the 23.8 px branch line.
        $this->assertGreaterThan(
            $fit['org_name']['base'],
            $fit['org_name_ne']['base'],
            'the Devanagari org name is the header lockup\'s dominant type size'
        );
        $this->assertGreaterThan(23.8, $fit['org_name_ne']['base']);

        $this->assertStringContainsString('{{org_name_size}}', $this->frontSource());
        $this->assertStringContainsString('{{org_name_ne_size}}', $this->frontSource());
        $this->assertStringContainsString('{{org_name_back_size}}', $this->backSource());
        $this->assertStringContainsString('{{org_name_ne_back_size}}', $this->backSource());
    }

    /**
     * BOTH lines of the org lockup must clear the navy hairline, on BOTH faces.
     *
     * This is the constraint that sizes and positions the whole header. The
     * width-solved 46 reproduced the scan's 39.8 mm of ink but stood 44 px tall
     * where the card's own condensed face is 32, so its ि/ी/ौ matras ran straight
     * through the rule — front and back. It went unnoticed because the collision
     * gate only knew about text nodes and reserved zones: a rule is a <line>, so it
     * was an obstacle to nothing. (It is now — collisions.mjs is the authoritative,
     * pixel-level version of this check; this test is the cheap one that a config
     * or SVG edit alone can trip.)
     *
     * Both sides are asserted, because the rule is a sandwich: the English name's
     * descenders come down onto it and the Devanagari matras come up into it, and
     * the previous version of this test only watched the second.
     *
     * Everything except the glyph extents is read out of the markup — rule y and
     * stroke-width, both baselines, and the size from config — so moving a line or
     * changing a size is enough to fail it. The extents themselves are MEASURED off
     * real renders through tools/idcard-preview (Chrome + the same Noto Serif
     * Devanagari the Docker image bakes in), because the tallest matra's top edge
     * quantises and a linear ratio is wrong by a pixel exactly where it matters:
     * at baseline 166, {{org_name_ne}} renders its ink top 37/40/41/41/43/44 px up
     * at sizes 42/43/44/45/46/47. Sizes off that table fall back to the steepest
     * ratio seen (47 -> 44), which errs toward failing.
     *
     * The clearance formula mirrors collisions.mjs exactly — clear ROWS between the
     * two, not a coordinate difference — and $MIN below is the same number as that
     * file's MIN_RULE_CLEARANCE, so the two now agree to the pixel. They did not
     * when this docblock first claimed it: the gate ran at 4 while this test ran at
     * 5, which let the pixel-level check pass a layout the cheap check rejected —
     * backwards. The gate was raised to 5 rather than this test lowered to 4,
     * because a gate looser than the unit test proves nothing extra. Keep them
     * equal, and change both together.
     *
     * Verified under the PRODUCTION rasteriser too (Imagick → librsvg 2.62 inside
     * the app image, per-node ink probes at 1:1): front 6 px above the rule and
     * 5 px below, back 5 px and 5 px — all at or above this minimum.
     */
    public function test_org_lockup_lines_clear_the_hairline_rule(): void
    {
        /** Measured ink top offset above the baseline, per configured size. */
        $NE_ASCENT = [42 => 37, 43 => 40, 44 => 41, 45 => 41, 46 => 43, 47 => 44];
        /** English line: measured ink extends 5.5 px below its baseline ("gg" in Druggists). */
        $EN_DESCENT = 5.5;
        $MIN = 5;

        $fit = config('id-cards.presets.ncda-portrait.text_fit');

        $faces = [
            'front' => [$this->frontSource(), (float) $fit['org_name_ne']['base']],
            'back' => [$this->backSource(), (float) $fit['org_name_ne_back']['base']],
        ];

        foreach ($faces as $face => [$svg, $size]) {
            $svg = preg_replace('/<!--.*?-->/s', '', $svg);

            preg_match('/<line\b[^>]*\by1="([\d.]+)"[^>]*stroke-width="([\d.]+)"/', $svg, $rule);
            $this->assertNotEmpty($rule, "{$face}: the navy hairline <line> was not found");
            $ruleTop = (float) $rule[1] - ((float) $rule[2] / 2);
            $ruleBottom = (float) $rule[1] + ((float) $rule[2] / 2);

            preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>\{\{org_name\}\}<\/text>/', $svg, $en);
            preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>\{\{org_name_ne\}\}<\/text>/', $svg, $ne);
            $this->assertNotEmpty($en, "{$face}: the {{org_name}} text node was not found");
            $this->assertNotEmpty($ne, "{$face}: the {{org_name_ne}} text node was not found");

            // English name sits ABOVE the rule: its descenders must stop short of it.
            // floor() because what the rasteriser paints is a whole ROW: a baseline of
            // 777 puts the last inked row at 782, not at 782.5, and the difference is
            // exactly one pixel of reported clearance.
            $enInkBottom = floor((float) $en[1] + $EN_DESCENT);
            $enClear = (int) floor($ruleTop - $enInkBottom) - 1;
            $this->assertGreaterThanOrEqual(
                $MIN,
                $enClear,
                sprintf(
                    '%s: {{org_name}} leaves %d px of clear card above the hairline (ink bottom %.1f, '.
                    'rule starts %.1f); >= %d required.',
                    $face, $enClear, $enInkBottom, $ruleTop, $MIN
                )
            );

            // Devanagari name sits BELOW it: its matras must stop short of it.
            $ascent = $NE_ASCENT[(int) $size] ?? (44 / 47) * $size;
            $neInkTop = (float) $ne[1] - $ascent;
            $neClear = (int) floor($neInkTop - $ruleBottom) - 1;
            $this->assertGreaterThanOrEqual(
                $MIN,
                $neClear,
                sprintf(
                    '%s: {{org_name_ne}} at %.0f px leaves %d px of clear card under the hairline '.
                    '(ink top %.1f, rule ends %.1f); >= %d required. At its width-solved 46 it CROSSES the rule.',
                    $face, $size, $neClear, $neInkTop, $ruleBottom, $MIN
                )
            );
        }
    }

    /**
     * The header's HORIZONTAL bound: shrink-to-fit has to keep the org lockup off
     * the caduceus emblem, on both faces.
     *
     * The lockup is centred on x=350 while the emblem sits in the left margin, so
     * a centred line touches the mark as soon as its rendered width passes
     * 2*(350 - emblemRight) — 492 px on the front, 496 on the back. The boxes
     * shipped at 560 / 540, i.e. ABOVE that threshold, which means shrink-to-fit
     * could not save the collision at all: a long enough Devanagari org name
     * simply capped at 560 and landed 34 px inside the emblem. NCDA's own English
     * line cleared it by 10 px. `selectable => true`, so this is every tenant's
     * hazard, not NCDA's.
     *
     * Everything except the required clear card is read out of the markup — the
     * emblem <image> box and the lockup's own text-anchor centre — so moving the
     * mark moves the requirement with it.
     *
     * @see tools/idcard-preview/collisions.mjs — both emblems are RESERVED zones there
     */
    public function test_org_lockup_boxes_keep_the_header_off_the_emblem(): void
    {
        $MIN_CLEAR = 4;

        $fit = config('id-cards.presets.ncda-portrait.text_fit');

        $faces = [
            'front' => [$this->frontSource(), ['org_name', 'org_name_ne']],
            'back' => [$this->backSource(), ['org_name_back', 'org_name_ne_back']],
        ];

        foreach ($faces as $face => [$svg, $specs]) {
            $svg = (string) preg_replace('/<!--.*?-->/s', '', $svg);

            preg_match('/<text[^>]*\bx="([\d.]+)"[^>]*\by="([\d.]+)"[^>]*>\{\{org_name\}\}<\/text>/', $svg, $en);
            preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>\{\{org_name_ne\}\}<\/text>/', $svg, $ne);
            $this->assertNotEmpty($en, "{$face}: the {{org_name}} node was not found");
            $this->assertNotEmpty($ne, "{$face}: the {{org_name_ne}} node was not found");

            $cx = (float) $en[1];
            $tallest = max((float) $fit[$specs[0]]['base'], (float) $fit[$specs[1]]['base']);
            // vertical band the lockup's ink can occupy
            $bandTop = min((float) $en[2], (float) $ne[1]) - $tallest;
            $bandBottom = max((float) $en[2], (float) $ne[1]);

            // The org-lockup emblem is the <image> that (a) sits entirely LEFT of
            // the lockup's centre and (b) overlaps the lockup's own vertical band.
            // Selected geometrically rather than by index or size, so it cannot
            // pick up the president-signature scribble (also a small unclipped
            // <image>, but 300 px lower) or the faint full-width watermark.
            preg_match_all('/<image\b[^>]*>/', $svg, $images);
            $emblems = [];
            foreach ($images[0] as $tag) {
                $num = function (string $n) use ($tag): ?float {
                    return preg_match('/\b'.$n.'="([\d.]+)"/', $tag, $m) ? (float) $m[1] : null;
                };
                [$ix, $iy, $iw, $ih] = [$num('x'), $num('y'), $num('width'), $num('height')];
                if ($ix === null || $iy === null || $iw === null || $ih === null) {
                    continue;
                }
                if ($ix + $iw > $cx) {
                    continue;   // not in the left margin
                }
                if ($iy > $bandBottom || $iy + $ih < $bandTop) {
                    continue;   // not in the lockup's band
                }
                $emblems[] = $ix + $iw;
            }

            $this->assertCount(
                1, $emblems,
                "{$face}: expected exactly one mark in the org lockup's left margin, found ".count($emblems)
            );
            $emblemRight = $emblems[0];

            // a centred line of width w reaches x = cx - w/2
            $bound = 2 * ($cx - $emblemRight - $MIN_CLEAR);

            foreach ($specs as $spec) {
                $this->assertArrayHasKey($spec, $fit, "text_fit.{$spec} is missing");
                $this->assertLessThanOrEqual(
                    $bound,
                    (float) $fit[$spec]['max_width'],
                    sprintf(
                        '%s: text_fit.%s.max_width is %s, but a line centred on x=%.0f may not exceed '.
                        '%.0f px without coming within %d px of the emblem (which ends at x=%.0f). '.
                        'Above that width shrink-to-fit stops protecting the mark entirely.',
                        $face, $spec, $fit[$spec]['max_width'], $cx, $bound, $MIN_CLEAR, $emblemRight
                    )
                );
            }
        }
    }

    /**
     * The header stack is a fixed vertical budget, and {{org_name_ne}} is what it
     * is spent on.
     *
     * Between the motto's ink (which does not move) and the chip bar there are 139
     * px, and the English name, the rule, the Devanagari name, the branch line and
     * the address line all have to fit inside them with clear card between each. It
     * is the reason the Devanagari line cannot simply be restored to the size that
     * reproduces the card's ink width — that size does fit the CARD, but not this
     * face's proportions.
     *
     * Asserted as the budget itself rather than as five coordinates, so a future
     * pass is free to re-spend it differently and only fails if it overspends.
     */
    public function test_front_header_stack_fits_between_the_motto_and_the_chip_bar(): void
    {
        $front = preg_replace('/<!--.*?-->/s', '', $this->frontSource());
        $size = (float) config('id-cards.presets.ncda-portrait.text_fit.org_name_ne.base');
        $NE_ASCENT = [42 => 37, 43 => 40, 44 => 41, 45 => 41, 46 => 43, 47 => 44];

        preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>औषधीको/u', $front, $motto);
        preg_match('/<rect x="0" y="(\d+)" width="638" height="\d+" fill="url\(#chipBar\)"\/>/', $front, $chip);
        preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>\{\{org_name_ne\}\}<\/text>/', $front, $ne);
        preg_match('/<text[^>]*\by="([\d.]+)"[^>]*>खुसिबु/u', $front, $address);
        $this->assertNotEmpty($motto, 'motto text node not found');
        $this->assertNotEmpty($chip, 'chip bar rect not found');
        $this->assertNotEmpty($ne, '{{org_name_ne}} text node not found');
        $this->assertNotEmpty($address, 'address text node not found');

        // measured ink extents: motto ends 6 px under its baseline, the address line 4
        $mottoInkBottom = (float) $motto[1] + 6;
        $addressInkBottom = (float) $address[1] + 4;
        $chipTop = (float) $chip[1];

        // the Devanagari line's own ink has to sit inside the budget too
        $neInkTop = (float) $ne[1] - ($NE_ASCENT[(int) $size] ?? (44 / 47) * $size);
        $this->assertGreaterThan(
            $mottoInkBottom,
            $neInkTop,
            'the Devanagari org name has grown up into the motto'
        );

        // nothing in the stack may reach the chip bar, and the motto keeps its air
        $this->assertLessThan(
            $chipTop,
            $addressInkBottom,
            'the address line has been pushed into the chip bar'
        );
        $this->assertGreaterThanOrEqual(
            3,
            (int) floor($chipTop - $addressInkBottom) - 1,
            'the address line leaves less than 3 px of clear card above the chip bar'
        );

        // and the budget is what it is: 139 px between the motto and the chip bar
        $budget = $chipTop - $mottoInkBottom - 1;
        $this->assertSame(
            139,
            (int) $budget,
            'the motto or the chip bar has moved — the header budget these baselines were solved against is gone'
        );
    }

    /**
     * The back's QR field fills ~24.9 mm of the card, as the physical card prints it —
     * the pre-calibration 200 px bitmap was under half that area. (Squareness itself is
     * the cross-layout invariant asserted in LayoutSvgContractTest.)
     */
    public function test_back_qr_is_printed_at_the_scanned_size(): void
    {
        preg_match_all('/<image\b[^>]*>/', $this->backSource(), $images);
        $qrTags = array_values(array_filter(
            $images[0],
            fn (string $tag): bool => str_contains($tag, '{{qr}}')
        ));
        $this->assertNotEmpty($qrTags, 'QR <image> not found on the back');

        preg_match('/\bwidth="([\d.]+)"/', $qrTags[0], $w);
        $this->assertNotEmpty($w, 'QR <image> has no width');

        $this->assertGreaterThanOrEqual(
            270,
            (float) $w[1],
            'the QR is drawn far smaller than the ~284 px (24 mm) the physical card prints'
        );
    }

    // ─────────────────────────────────────────────────────────────
    // Latin data on a Devanagari card
    // ─────────────────────────────────────────────────────────────

    /**
     * Families that carry A–Z/a–z in this repo's serif set.
     *
     * NotoSerifDevanagari-{Regular,Bold}.ttf carry NONE. Their cmap is
     * `20-23 25 27-3f 5b-5f 7b-7e a0 ad d7 f7 2bc 900-97f 1cd0-1cf6 1cf8-1cf9
     * 200b-200d 2010 2013-2014 2018-2019 201c-201d 2026 20b9 20f0 2212 25cc
     * a830-a839 a8e0-a8ff` (verified with `fc-scan --format '%{charset}'`) —
     * digits and punctuation, and not one Latin letter. A stack that names only
     * that family therefore hands every Latin run to whatever the NEXT family
     * resolves to; with a bare generic `serif` that is fontconfig's choice, which
     * is DejaVu Serif on any image where Noto Serif is not installed. Naming the
     * Latin serif explicitly is free — Noto Serif carries no Devanagari, so
     * Devanagari runs still fall through to Noto Serif Devanagari exactly as
     * before (verified byte-identical through real librsvg in the production
     * image).
     */
    private const LATIN_SERIF_FAMILIES = ['Noto Serif', 'Marcellus'];

    /**
     * Every text node that draws DATA (as opposed to a fixed Devanagari literal
     * baked into the layout) must name a Latin-capable serif in its stack.
     *
     * Asserted over the SUBSTITUTED output, not the source, so it covers what is
     * actually handed to the rasteriser — including any node a future edit adds.
     * Nodes whose content is a fixed literal (the motto, the branch line, the
     * परिचय पत्र chip) are exempt: they can never be anything but Devanagari.
     */
    public function test_every_data_bearing_node_names_a_latin_serif(): void
    {
        $dataTokens = '/\{\{[a-zA-Z0-9_]+\}\}/';

        foreach (['front' => $this->frontSource(), 'back' => $this->backSource()] as $side => $svg) {
            $svg = (string) preg_replace('/<!--.*?-->/s', '', $svg);

            // font-family inherited from a wrapping <g>, for the row ladder / bullet list
            preg_match_all('/<g\b[^>]*font-family="([^"]*)"/', $svg, $groups);
            $inherited = $groups[1][0] ?? '';

            preg_match_all('/<text\b([^>]*)>(.*?)<\/text>/s', $svg, $nodes, PREG_SET_ORDER);
            $this->assertNotEmpty($nodes, "{$side}: no text nodes found");

            $checked = 0;
            foreach ($nodes as [, $attrs, $content]) {
                if (! preg_match($dataTokens, $content)) {
                    continue;   // fixed Devanagari literal — exempt
                }
                $checked++;

                $stack = preg_match('/font-family="([^"]*)"/', $attrs, $f) ? $f[1] : $inherited;

                $namesLatin = false;
                foreach (self::LATIN_SERIF_FAMILIES as $family) {
                    // "Noto Serif Devanagari" contains "Noto Serif", so require the
                    // family as a WHOLE comma-separated entry, not as a substring.
                    foreach (array_map('trim', explode(',', $stack)) as $entry) {
                        if ($entry === $family) {
                            $namesLatin = true;

                            break 2;
                        }
                    }
                }

                $this->assertTrue(
                    $namesLatin,
                    "{$side}: the node drawing \"".trim($content)."\" declares font-family \"{$stack}\", ".
                    'which names no Latin-capable serif. Member names, firm names and the "Lifetime" '.
                    'expiry literal are routinely Latin, and Noto Serif Devanagari has no A-Z/a-z at '.
                    'all — that text would silently drop to the container\'s generic serif.'
                );
            }

            $this->assertGreaterThan(0, $checked, "{$side}: no data-bearing text node was checked");
        }
    }

    /**
     * End-to-end with a Latin member name AND a Latin firm name: both reach the
     * front, and both are drawn by a node whose stack leads with the Latin serif.
     */
    public function test_front_renders_a_latin_member_and_firm_in_the_latin_serif(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, $this->latinSamplePayload());
        $front = $this->spy->svgs[0];

        foreach (['Shiva Prasad Pant', 'S.P. Pharma Suppliers', 'Swayambhu, Kathmandu'] as $value) {
            $this->assertStringContainsString($value, $front, "\"{$value}\" must render on the front");

            $this->assertSame(
                1,
                preg_match('/<text\b([^>]*)>'.preg_quote($value, '/').'<\/text>/', $front, $node),
                "the node drawing \"{$value}\" was not found"
            );
            $this->assertMatchesRegularExpression(
                '/font-family="Noto Serif,/',
                $node[1],
                "\"{$value}\" is drawn by a node whose stack does not lead with the Latin 'Noto Serif'"
            );
        }

        // the Devanagari fallback must still be named, or Nepali names lose their face
        $this->assertStringNotContainsString('font-family="Noto Serif, serif"', $front);
    }

    /**
     * A LIFETIME card prints the ASCII literal "Lifetime" inside an otherwise
     * Devanagari line (समाप्ती मिति : Lifetime). That word is the reason the back's
     * expiry node needed the Latin serif too — it is the one string on this card
     * that is guaranteed Latin regardless of what the tenant or the member is
     * called.
     */
    public function test_back_lifetime_expiry_is_drawn_by_a_latin_capable_node(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();

        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'serial' => 'IDC-20260701-NCDALIFE',
            'valid_from' => '2026-07-01',
            'valid_until' => null,     // no expiry ⇒ Renderer prints "Lifetime"
        ]);

        $this->renderer()->render($template, $issue, $this->latinSamplePayload());
        $back = $this->spy->svgs[1];

        $this->assertSame(
            1,
            preg_match('/<text\b([^>]*)>समाप्ती मिति : ([^<]*)<\/text>/u', $back, $node),
            'the समाप्ती मिति expiry node was not found on the back'
        );
        $this->assertSame('Lifetime', trim($node[2]), 'a card with no valid_until must print "Lifetime"');
        $this->assertMatchesRegularExpression(
            '/font-family="Noto Serif,/',
            $node[1],
            'the expiry node must lead with the Latin serif — "Lifetime" has no glyphs in Noto Serif Devanagari'
        );
    }

    /**
     * The serif @font-face block is emitted ONLY for layouts that name the serif
     * families, and it is memoised.
     *
     * Every one of the 19 shipped layout SVGs carries {{fonts_style}}, so adding
     * the four Noto Serif faces to Renderer::fontStyleBlock() unconditionally put
     * +2.22 MB of base64 into EIGHT presets that name no serif family at all —
     * twice per card, rebuilt from disk on every call, and inert either way
     * because librsvg ignores @font-face. Both halves of that are pinned here.
     */
    public function test_serif_font_block_is_scoped_to_layouts_that_name_it(): void
    {
        Storage::fake('private');

        $block = new \ReflectionMethod(Renderer::class, 'fontStyleBlock');
        $block->setAccessible(true);
        $renderer = $this->renderer();

        $ncda = $block->invoke($renderer, $this->frontSource());
        $other = $block->invoke(
            $renderer,
            (string) file_get_contents(resource_path('idcards/layouts/vertical-standard/front.svg'))
        );

        $this->assertStringContainsString("font-family:'Noto Serif'", $ncda);
        $this->assertStringContainsString("font-family:'Noto Serif Devanagari'", $ncda);

        $this->assertStringNotContainsString(
            "font-family:'Noto Serif'", $other,
            'vertical-standard names no serif family, so it must not carry the serif @font-face rules'
        );
        $this->assertStringContainsString(
            "font-family:'Noto Sans'", $other,
            'the sans faces are still emitted for every layout'
        );

        $this->assertGreaterThan(
            strlen($other) + 2_000_000,
            strlen($ncda),
            'the serif faces are ~2.2 MB of base64; a non-serif layout must not be paying for them'
        );

        // …and the block is memoised: two calls return the SAME string, and the
        // second one does no work (the caches are static, keyed by variant).
        $this->assertSame($ncda, $block->invoke($renderer, $this->frontSource()));
        $this->assertSame($other, $block->invoke($this->renderer(), (string) file_get_contents(
            resource_path('idcards/layouts/vertical-standard/front.svg')
        )), 'a fresh Renderer must hit the same memoised block');
    }

    public function test_ncda_default_field_slot_map_is_wired(): void
    {
        $map = TenantIdCard::ncdaDefaultFieldSlotMap();

        // Exactly six labelled entries alias onto {{field_slot_1..6}}.
        $rows = array_filter(
            $map,
            fn (array $f): bool => isset($f['label_ne']) && trim($f['label_ne']) !== ''
        );
        $this->assertCount(6, $rows, 'NCDA card has six configurable field-slot rows');

        // firm_name / firm_address feed the dedicated firm row — no label_ne, so they
        // do NOT consume a numbered slot; estd is a branding literal.
        $tokens = array_column($map, 'token');
        $this->assertContains('firm_name', $tokens);
        $this->assertContains('firm_address', $tokens);
        $this->assertContains('estd', $tokens);

        // defaultFieldSlotMap() branches to the NCDA map by preset key.
        $this->assertSame($map, TenantIdCard::defaultFieldSlotMap('ncda-portrait'));
        $this->assertNotSame($map, TenantIdCard::defaultFieldSlotMap('institutional-portrait-v2'));
    }
}
