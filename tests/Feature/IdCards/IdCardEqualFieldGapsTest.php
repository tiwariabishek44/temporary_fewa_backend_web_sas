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
 * Renderer::redistributeFieldRows() — when a tenant configures fewer than
 * six field-slot rows, stripBlankFieldGroups() already removes the blank
 * `<g data-field="field_slot_N">` rows wholesale, but until this fix the
 * SURVIVORS kept their ORIGINAL fixed y-positions (682/718/754/790/826/862,
 * 36px apart), leaving an ugly uneven double-gap wherever a middle row was
 * removed. This test drives the REAL Renderer end-to-end (never a Livewire
 * fragment — see CLAUDE.md's Livewire full-page testing note: this is a
 * service-layer/SVG-geometry concern, and Livewire::test() would prove
 * nothing about the rendered SVG output) and asserts the surviving rows land
 * evenly spread across the SAME top-to-bottom span the full six-row set
 * already occupied — matching the pattern in
 * InstitutionalPortraitV2SignatureUnificationTest (fake driver spying on the
 * rendered SVG string).
 */
class IdCardEqualFieldGapsTest extends TestCase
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
        ]);
    }

    private function makeIssue(IdCardTemplate $template): IdCardIssue
    {
        return IdCardIssue::factory()->for($template, 'template')->create([
            'valid_from' => '2026-07-01',
            'valid_until' => '2027-06-30',
        ]);
    }

    /**
     * All six field-slot rows populated — the common/default case. Proves
     * the redistribution formula is a NO-OP here: top=682, bottom=862, N=6
     * gives gaps of exactly 36px, reproducing today's fixed y-values
     * byte-for-byte. Locks in the no-regression guarantee.
     */
    public function test_all_six_populated_rows_keep_their_original_evenly_spaced_positions(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $payload = ['name' => 'Full Slot Member'];
        for ($n = 1; $n <= 6; $n++) {
            $payload["field_slot_{$n}"] = "Value {$n}";
            $payload["field_slot_{$n}_label"] = "Label {$n}";
        }

        $this->renderer()->render($template, $issue, $payload);
        $front = $this->spy->svgs[0];

        foreach ([682, 718, 754, 790, 826, 862] as $y) {
            $this->assertStringContainsString('x="40" y="'.$y.'"', $front, "row label at y={$y} must be unchanged");
            $this->assertStringContainsString('x="228" y="'.$y.'"', $front, "row value at y={$y} must be unchanged");
        }

        // नाम — the fixed, non-configurable row above this block — is never
        // touched by the redistribution, regardless of how many field_slot_N
        // rows survive.
        $this->assertStringContainsString('x="40" y="646"', $front);
    }

    /**
     * Only field_slot_1, field_slot_2, field_slot_4 and field_slot_6 are
     * populated (3 and 5 are absent from the payload -> blank -> their rows
     * are stripped entirely by stripBlankFieldGroups() before redistribution
     * ever runs). The 4 survivors' ORIGINAL y-values were 682, 718, 790, 862
     * (uneven: removing row 3 leaves a 72px gap where a single 36px step
     * used to be). redistributeFieldRows() must re-space them evenly across
     * the SAME 682..862 span: gaps of (862-682)/3 = 60px -> 682, 742, 802, 862.
     */
    public function test_four_surviving_rows_are_evenly_redistributed_across_the_original_span(): void
    {
        Storage::fake('private');
        $template = $this->makeTemplate();
        $issue = $this->makeIssue($template);

        $payload = [
            'name' => 'Partial Slot Member',
            'field_slot_1' => 'Value 1', 'field_slot_1_label' => 'Label 1',
            'field_slot_2' => 'Value 2', 'field_slot_2_label' => 'Label 2',
            'field_slot_4' => 'Value 4', 'field_slot_4_label' => 'Label 4',
            'field_slot_6' => 'Value 6', 'field_slot_6_label' => 'Label 6',
            // field_slot_3 / field_slot_5 (and their labels) deliberately
            // absent -> resolve blank -> stripBlankFieldGroups() removes
            // their rows wholesale before redistribution runs.
        ];

        $this->renderer()->render($template, $issue, $payload);
        $front = $this->spy->svgs[0];

        // The blank rows are fully gone — not just their values.
        $this->assertStringNotContainsString('data-field="field_slot_3"', $front);
        $this->assertStringNotContainsString('data-field="field_slot_5"', $front);

        // Surviving rows landed at the evenly-redistributed positions, not
        // their original fixed ones.
        foreach ([682, 742, 802, 862] as $y) {
            $this->assertStringContainsString('x="40" y="'.$y.'"', $front, "row label must land at redistributed y={$y}");
            $this->assertStringContainsString('x="228" y="'.$y.'"', $front, "row value must land at redistributed y={$y}");
        }

        // The original fixed positions for the rows that MOVED (field_slot_2
        // was y=718, field_slot_4 was y=790) must be gone entirely.
        $this->assertStringNotContainsString('y="718"', $front, 'field_slot_2 must have moved off its original position');
        $this->assertStringNotContainsString('y="790"', $front, 'field_slot_4 must have moved off its original position');

        // Content still renders correctly at its new position.
        $this->assertStringContainsString('Value 1', $front);
        $this->assertStringContainsString('Value 2', $front);
        $this->assertStringContainsString('Value 4', $front);
        $this->assertStringContainsString('Value 6', $front);

        // नाम stays put regardless of how the configurable rows below it move.
        $this->assertStringContainsString('x="40" y="646"', $front);
    }
}
