<?php

namespace Tests\Unit\Forms;

use App\Models\District;
use App\Models\File;
use App\Models\Form;
use App\Models\FormField;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Support\Forms\AnswerRenderer;
use App\Support\Forms\FieldType;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 12 — AnswerRenderer: the single per-type display layer shared by the
 * SubmissionsTable and the export. Each test pins one shape from the Phase 3
 * answers contract (scalars, select/radio label resolution, checkbox join,
 * location name resolution, file → signed link, date formatting).
 */
class AnswerRendererTest extends TestCase
{
    use RefreshDatabase;

    private function field(string $type, array $overrides = []): FormField
    {
        $form = Form::factory()->create();

        return FormField::factory()->for($form)->create(array_merge([
            'type' => $type,
            'key' => 'k_'.$type,
        ], $overrides));
    }

    private function file(string $path, string $name, string $mime = 'application/pdf'): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => $name,
            'mime_type' => $mime,
            'scope' => 'private',
            'collection' => 'form-uploads',
        ]);
    }

    public function test_scalar_text_renders_raw_string(): void
    {
        $field = $this->field(FieldType::TEXT);

        $this->assertSame('Hello world', app(AnswerRenderer::class)->toText($field, 'Hello world'));
    }

    public function test_null_value_renders_em_dash(): void
    {
        $field = $this->field(FieldType::TEXT);

        $this->assertSame('—', app(AnswerRenderer::class)->toText($field, null));
        $this->assertSame('—', app(AnswerRenderer::class)->toText($field, ''));
    }

    public function test_select_resolves_option_value_to_label(): void
    {
        $field = $this->field(FieldType::SELECT, [
            'options_json' => [
                ['value' => 'a', 'label_en' => 'Apple', 'label_ne' => 'स्याउ'],
                ['value' => 'b', 'label_en' => 'Banana', 'label_ne' => 'केरा'],
            ],
        ]);

        $this->assertSame('Banana', app(AnswerRenderer::class)->toText($field, 'b'));
    }

    public function test_radio_unknown_option_falls_back_to_raw_value(): void
    {
        $field = $this->field(FieldType::RADIO, [
            'options_json' => [['value' => 'a', 'label_en' => 'Apple']],
        ]);

        // An option that no longer exists must still render something legible.
        $this->assertSame('zzz', app(AnswerRenderer::class)->toText($field, 'zzz'));
    }

    public function test_checkbox_joins_resolved_labels(): void
    {
        $field = $this->field(FieldType::CHECKBOX, [
            'options_json' => [
                ['value' => 'a', 'label_en' => 'Apple'],
                ['value' => 'b', 'label_en' => 'Banana'],
                ['value' => 'c', 'label_en' => 'Cherry'],
            ],
        ]);

        $this->assertSame('Apple, Cherry', app(AnswerRenderer::class)->toText($field, ['a', 'c']));
    }

    public function test_location_resolves_ids_to_names(): void
    {
        $province = Province::query()->create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $district = District::query()->create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'is_active' => true]);
        $ll = LocalLevel::query()->create(['district_id' => $district->id, 'name_en' => 'Kageshwori', 'name_ne' => 'कागेश्वरी', 'is_active' => true]);

        $field = $this->field(FieldType::LOCATION);

        $rendered = app(AnswerRenderer::class)->toText($field, [
            'province_id' => $province->id,
            'district_id' => $district->id,
            'local_level_id' => $ll->id,
        ]);

        $this->assertSame('Kageshwori, Kathmandu, Bagmati', $rendered);
    }

    public function test_location_handles_partial_depth(): void
    {
        $province = Province::query()->create(['name_en' => 'Gandaki', 'is_active' => true]);

        $field = $this->field(FieldType::LOCATION);

        $rendered = app(AnswerRenderer::class)->toText($field, ['province_id' => $province->id]);

        $this->assertSame('Gandaki', $rendered);
    }

    public function test_date_is_formatted(): void
    {
        $field = $this->field(FieldType::DATE);

        $this->assertSame('2026-06-10', app(AnswerRenderer::class)->toText($field, '2026-06-10'));
    }

    public function test_single_file_renders_original_name_for_text(): void
    {
        $file = $this->file('form-uploads/abc.pdf', 'resume.pdf');

        $field = $this->field(FieldType::FILE);

        $this->assertSame('resume.pdf', app(AnswerRenderer::class)->toText($field, $file->id));
    }

    public function test_multiple_files_join_original_names_for_text(): void
    {
        $a = $this->file('form-uploads/a.pdf', 'a.pdf');
        $b = $this->file('form-uploads/b.pdf', 'b.pdf');

        $field = $this->field(FieldType::FILE);

        $this->assertSame('a.pdf, b.pdf', app(AnswerRenderer::class)->toText($field, [$a->id, $b->id]));
    }

    public function test_files_returns_signed_links_for_html_rendering(): void
    {
        $file = $this->file('form-uploads/abc.pdf', 'resume.pdf');

        $field = $this->field(FieldType::FILE);

        $links = app(AnswerRenderer::class)->fileLinks($field, $file->id);

        $this->assertCount(1, $links);
        $this->assertSame('resume.pdf', $links[0]['name']);

        // Download link: existing signed route, forces a download (no preview flag).
        $this->assertStringContainsString('/files/private/', $links[0]['download_url']);
        $this->assertStringContainsString('signature=', $links[0]['download_url']); // signed route
        $this->assertStringNotContainsString('preview=1', $links[0]['download_url']);

        // Preview link: same signed route but carries preview=1 so the controller
        // serves the bytes inline (Content-Disposition: inline) for the modal.
        $this->assertStringContainsString('/files/private/', $links[0]['preview_url']);
        $this->assertStringContainsString('signature=', $links[0]['preview_url']); // still signed
        $this->assertStringContainsString('preview=1', $links[0]['preview_url']);
    }

    public function test_file_link_kind_is_pdf_for_pdf_mime(): void
    {
        $file = $this->file('form-uploads/abc.pdf', 'resume.pdf', 'application/pdf');

        $links = app(AnswerRenderer::class)->fileLinks($this->field(FieldType::FILE), $file->id);

        $this->assertSame('pdf', $links[0]['kind']);
    }

    public function test_file_link_kind_is_image_for_image_mime(): void
    {
        $file = $this->file('form-uploads/photo.png', 'photo.png', 'image/png');

        $links = app(AnswerRenderer::class)->fileLinks($this->field(FieldType::FILE), $file->id);

        $this->assertSame('image', $links[0]['kind']);
    }

    public function test_file_link_kind_is_other_for_unsupported_mime(): void
    {
        $file = $this->file('form-uploads/sheet.docx', 'sheet.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $links = app(AnswerRenderer::class)->fileLinks($this->field(FieldType::FILE), $file->id);

        $this->assertSame('other', $links[0]['kind']);
    }

    public function test_svg_is_kind_other_to_prevent_inline_xss(): void
    {
        // SECURITY: an SVG can carry <script>; previewing it inline same-origin
        // would run that script in the admin session. SVG must be classified as
        // `other` (download-only, never inline-previewed) — for BOTH the mime
        // signal and the extension fallback.
        $byMime = $this->file('form-uploads/evil.svg', 'evil.svg', 'image/svg+xml');
        $byExtension = $this->file('form-uploads/legacy.svg', 'legacy.svg', 'application/octet-stream');

        $byMimeLinks = app(AnswerRenderer::class)->fileLinks($this->field(FieldType::FILE), $byMime->id);
        $byExtensionLinks = app(AnswerRenderer::class)->fileLinks($this->field(FieldType::FILE), $byExtension->id);

        $this->assertSame('other', $byMimeLinks[0]['kind'], 'SVG by mime must be other (no inline preview)');
        $this->assertSame('other', $byExtensionLinks[0]['kind'], 'SVG by extension must be other (no inline preview)');
    }

    public function test_file_link_kind_falls_back_to_extension_when_mime_missing(): void
    {
        // A legacy file row with no/generic mime: kind must still derive from the
        // path extension so previews keep working for older uploads.
        $image = $this->file('form-uploads/legacy.jpg', 'legacy.jpg', 'application/octet-stream');
        $pdf = $this->file('form-uploads/legacy.pdf', 'legacy.pdf', '');

        $imageLinks = app(AnswerRenderer::class)->fileLinks($this->field(FieldType::FILE), $image->id);
        $pdfLinks = app(AnswerRenderer::class)->fileLinks($this->field(FieldType::FILE), $pdf->id);

        $this->assertSame('image', $imageLinks[0]['kind']);
        $this->assertSame('pdf', $pdfLinks[0]['kind']);
    }

    public function test_image_answer_renders_as_a_file_link_and_name_not_blank(): void
    {
        // LANDMINE: without IMAGE in toText()/fileLinks() an image answer (a File
        // id, same shape as FILE) would render blank. It must resolve to the file
        // name for text and to an inline-previewable signed link for HTML.
        $file = $this->file('form-uploads/crop.jpg', 'crop.jpg', 'image/jpeg');
        $field = $this->field(FieldType::IMAGE);

        $this->assertSame('crop.jpg', app(AnswerRenderer::class)->toText($field, $file->id));

        $links = app(AnswerRenderer::class)->fileLinks($field, $file->id);
        $this->assertCount(1, $links);
        $this->assertSame('crop.jpg', $links[0]['name']);
        $this->assertSame('image', $links[0]['kind']);
        $this->assertStringContainsString('/files/private/', $links[0]['download_url']);
        $this->assertStringContainsString('preview=1', $links[0]['preview_url']);
    }

    public function test_image_answer_with_no_value_renders_em_dash(): void
    {
        $field = $this->field(FieldType::IMAGE);

        $this->assertSame('—', app(AnswerRenderer::class)->toText($field, null));
        $this->assertSame([], app(AnswerRenderer::class)->fileLinks($field, null));
    }

    public function test_file_links_empty_for_non_file_field(): void
    {
        $field = $this->field(FieldType::TEXT);

        $this->assertSame([], app(AnswerRenderer::class)->fileLinks($field, 'hello'));
    }

    public function test_file_links_empty_for_blank_value(): void
    {
        $field = $this->field(FieldType::FILE);

        $this->assertSame([], app(AnswerRenderer::class)->fileLinks($field, null));
        $this->assertSame([], app(AnswerRenderer::class)->fileLinks($field, ''));
        $this->assertSame([], app(AnswerRenderer::class)->fileLinks($field, []));
    }
}
