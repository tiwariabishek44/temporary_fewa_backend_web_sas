<?php

namespace Tests\Feature\IdCards;

use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\Rendering\IdCardRendererDriver;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Two visual/behavioural changes to institutional-portrait-v2, driven through
 * the REAL Renderer (never a Livewire fragment):
 *
 *   1. The president/approver signature image on the FRONT ("प्रमाणित गर्ने") is
 *      drawn at DOUBLE its original footprint (300x68, was 150x34), STRADDLING
 *      the member photo's bottom edge 50/50 (photo ends at y=516; image
 *      y=482 = 516-68/2, so 34px overlaps up into the photo and 34px extends
 *      down below it). The caption + president-name text baselines preserve
 *      the original ~22px offset from the signature's new bottom edge
 *      (482, then y=572, y=594) — "नाम" and every row below are BYTE-IDENTICAL
 *      in position to before this change.
 *
 *   2. The BACK's "अधिकृत हस्ताक्षर" (Authorised/Official Signature) now reuses
 *      the SAME {{president_signature}} token instead of a separately-uploaded
 *      {{secretary_signature}} — one uploaded image, shown in both places. This
 *      is a shared-SVG-layout change (a token swap in back.svg), not per-tenant
 *      data, so it applies platform-wide to every tenant on this preset
 *      automatically — verified here with TWO differently-configured
 *      templates (one with only a president signature, one with a DIFFERENT
 *      image for each) to prove it is generic, not special-cased. Its image is
 *      ALSO doubled to the same 300x68 footprint the front now uses (was
 *      150x34), right/bottom edges held fixed so it grows left/up into empty
 *      space; the underline and its centred label move with it.
 */
class InstitutionalPortraitV2SignatureUnificationTest extends TestCase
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

    private function makeSignatureFile(string $path, string $content = 'fake-png-bytes'): File
    {
        Storage::disk('private')->put($path, $content);

        return File::query()->create([
            'disk' => 'private', 'path' => $path, 'original_name' => basename($path),
            'mime_type' => 'image/png', 'size' => strlen($content),
            'scope' => 'private', 'collection' => 'id_card_template_signature',
        ]);
    }

    private function makeTemplate(?int $presidentFileId, ?int $secretaryFileId): IdCardTemplate
    {
        return IdCardTemplate::factory()->create([
            'preset_key' => 'institutional-portrait-v2',
            'layout_key' => 'institutional-portrait-v2',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'president_signature_file_id' => $presidentFileId,
            'secretary_signature_file_id' => $secretaryFileId,
        ]);
    }

    private function makeIssue(IdCardTemplate $template): IdCardIssue
    {
        return IdCardIssue::factory()->for($template, 'template')->create([
            'valid_from' => '2026-07-01',
            'valid_until' => '2027-06-30',
        ]);
    }

    // ── 1. Front signature: doubled size, repositioned, rows below unchanged ──

    public function test_front_signature_is_doubled_and_overlaps_the_photo_by_half(): void
    {
        Storage::fake('private');
        $signature = $this->makeSignatureFile('sig/president.png');
        $template = $this->makeTemplate($signature->id, null);
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, ['name' => 'Test Member']);
        $front = $this->spy->svgs[0];

        // Doubled footprint (300x68, was 150x34), centred (x=169..469, mid 319 —
        // matches the card's own centre, same as the photo/logo/org-name column).
        $this->assertStringContainsString('width="300" height="68"', $front);
        // Vertically centred on the photo's bottom edge (photo: y=306, height=210
        // → bottom=516). y=482 is 68px above the OLD flush position of 516, i.e.
        // 482 + 68/2 == 516 — the image straddles the boundary in a true 50/50
        // split: 34px overlapping up into the photo, 34px extending below it.
        $this->assertStringContainsString('x="169" y="482"', $front);

        // Caption + president-name text preserve the original ~22px offset from
        // the signature's new bottom edge (482+68=550) — and "नाम" (the one fixed
        // row never wrapped in a hide-if-blank group, so it always renders
        // regardless of the field-slot map) is BYTE-IDENTICAL to before this change.
        $this->assertStringContainsString('y="572"', $front); // प्रमाणित गर्ने caption
        $this->assertStringContainsString('y="594"', $front); // president_name
        $this->assertStringContainsString('x="40" y="646"', $front); // नाम row, unmoved

        // The OLD flush-against-photo position must be gone.
        $this->assertStringNotContainsString('x="169" y="516"', $front, 'the OLD flush-against-photo signature position must be gone');
    }

    // ── 2. Back "official signature" reuses the president signature image ──

    public function test_back_official_signature_reuses_the_president_signature_not_a_separate_secretary_one(): void
    {
        Storage::fake('private');
        $president = $this->makeSignatureFile('sig/president-a.png', 'president-bytes-AAA');
        $secretary = $this->makeSignatureFile('sig/secretary-b.png', 'secretary-bytes-BBB');
        $template = $this->makeTemplate($president->id, $secretary->id);
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, ['name' => 'Test Member']);
        $back = $this->spy->svgs[1];

        $presidentDataUri = base64_encode('president-bytes-AAA');
        $secretaryDataUri = base64_encode('secretary-bytes-BBB');

        $this->assertStringContainsString($presidentDataUri, $back, 'the back must embed the PRESIDENT signature bytes');
        $this->assertStringNotContainsString($secretaryDataUri, $back, 'the back must NOT embed the separately-uploaded secretary signature — it is unified now');
    }

    /**
     * The back "अधिकृत हस्ताक्षर" (Authorised Signature) image is doubled to the
     * SAME 300x68 footprint the front signature already uses (was 150x34) — a
     * deliberate cross-face consistency. Right edge (430+150=580) and bottom
     * edge (874+34=908) are held fixed, so the enlargement grows left/up; the
     * underline and its centred label move with it.
     */
    public function test_back_signature_is_doubled_to_match_the_fronts_footprint(): void
    {
        Storage::fake('private');
        $signature = $this->makeSignatureFile('sig/president.png');
        $template = $this->makeTemplate($signature->id, null);
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, ['name' => 'Test Member']);
        $back = $this->spy->svgs[1];

        // Doubled footprint (300x68, was 150x34), right/bottom edges preserved:
        // old 430+150=580 == new 280+300=580; old 874+34=908 == new 840+68=908.
        $this->assertStringContainsString('x="280" y="840" width="300" height="68"', $back);
        // Underline widened to span the doubled image; label recentred on its
        // new midpoint ((280+598)/2=439, was (418+598)/2=508).
        $this->assertStringContainsString('x1="280" y1="914" x2="598" y2="914"', $back);
        $this->assertStringContainsString('x="439" y="936"', $back);

        // The OLD flush 150x34 footprint must be gone.
        $this->assertStringNotContainsString('x="430" y="874" width="150" height="34"', $back, 'the OLD half-size back signature position must be gone');
    }

    /**
     * The reuse is a LAYOUT change (a token swap in the shared SVG), not
     * per-tenant data — so it must hold generically, not just for one
     * "special" template. Proven here with a SECOND, differently-configured
     * template (no secretary signature at all — the common real-world case).
     */
    public function test_signature_unification_is_generic_across_differently_configured_templates(): void
    {
        Storage::fake('private');
        $president = $this->makeSignatureFile('sig/only-president.png', 'only-president-bytes');
        $template = $this->makeTemplate($president->id, null); // no secretary signature ever uploaded
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, ['name' => 'Another Member']);
        $back = $this->spy->svgs[1];

        $this->assertStringContainsString(base64_encode('only-president-bytes'), $back, "the back must show this tenant's OWN president signature");
    }

    /**
     * Front and back must show IDENTICAL bytes for the SAME template — the
     * whole point of "one uploaded signature image, shown in both places".
     */
    public function test_front_and_back_show_byte_identical_signature_images(): void
    {
        Storage::fake('private');
        $signature = $this->makeSignatureFile('sig/shared.png', 'shared-signature-bytes');
        $template = $this->makeTemplate($signature->id, null);
        $issue = $this->makeIssue($template);

        $this->renderer()->render($template, $issue, ['name' => 'Test Member']);
        [$front, $back] = $this->spy->svgs;

        $dataUri = base64_encode('shared-signature-bytes');
        $this->assertStringContainsString($dataUri, $front);
        $this->assertStringContainsString($dataUri, $back);
    }
}
