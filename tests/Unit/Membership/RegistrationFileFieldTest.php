<?php

namespace Tests\Unit\Membership;

use App\Models\File;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Membership\RegistrationFieldRenderer;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS1 — Unified custom-fields backbone: the `file` registration field type.
 *
 * A `file` field's stored ANSWER is a files.id (single) or an array of ids
 * (when options.multiple). It is validated (the id(s) must reference existing
 * `files` rows), stored exactly like every other field (one
 * membership_request_field_values row + a custom_field_values JSON entry), and
 * resolved for display to filename(s) (toText) or signed preview/download URLs
 * (fileLinks) via the shared RegistrationFieldRenderer.
 */
class RegistrationFileFieldTest extends TestCase
{
    use RefreshDatabase;

    private function membershipType(): MembershipType
    {
        return MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
        ]);
    }

    private function fileField(MembershipType $type, array $options = []): RegistrationField
    {
        $field = RegistrationField::create([
            'code' => 'applicant_photo',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Applicant Photo',
            'label_ne' => 'आवेदकको फोटो',
            'options' => array_merge([
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'max_kb' => 5120,
                'multiple' => false,
            ], $options),
            'order_index' => 1,
            'is_active' => true,
        ]);

        $field->update(['for_membership_type_ids' => [$type->id]]);

        return $field->fresh();
    }

    private function storedFile(string $name = 'photo.jpg', string $mime = 'image/jpeg'): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/registration_field/'.\Illuminate\Support\Str::uuid().'.jpg',
            'original_name' => $name,
            'mime_type' => $mime,
            'scope' => 'private',
            'collection' => 'registration_field',
        ]);
    }

    public function test_file_is_a_registered_field_type(): void
    {
        $this->assertcontains(RegistrationField::TYPE_FILE, RegistrationField::FIELD_TYPES);
        $this->assertSame('file', RegistrationField::TYPE_FILE);
    }

    public function test_file_field_accepts_a_valid_files_id_as_the_answer(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);
        $file = $this->storedFile();

        $validated = app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => $file->id], $type->id);

        // The answer is normalized to the file id.
        $this->assertSame($file->id, (int) $validated['applicant_photo']);
    }

    public function test_file_field_rejects_a_nonexistent_files_id(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => 999999], $type->id);
    }

    public function test_file_field_rejects_a_missing_required_answer(): void
    {
        $type = $this->membershipType();
        $this->fileField($type);

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => null], $type->id);
    }

    public function test_multiple_file_field_accepts_an_array_of_ids(): void
    {
        $type = $this->membershipType();
        $this->fileField($type, ['multiple' => true]);
        $a = $this->storedFile('a.pdf', 'application/pdf');
        $b = $this->storedFile('b.pdf', 'application/pdf');

        $validated = app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => [$a->id, $b->id]], $type->id);

        $this->assertSame([$a->id, $b->id], array_map('intval', $validated['applicant_photo']));
    }

    public function test_multiple_file_field_rejects_an_array_containing_a_bad_id(): void
    {
        $type = $this->membershipType();
        $this->fileField($type, ['multiple' => true]);
        $a = $this->storedFile();

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)
            ->validateFieldValues(['applicant_photo' => [$a->id, 888888]], $type->id);
    }

    public function test_renderer_resolves_single_file_answer_to_filename(): void
    {
        $type = $this->membershipType();
        $field = $this->fileField($type);
        $file = $this->storedFile('resume.pdf', 'application/pdf');

        $rendered = app(RegistrationFieldRenderer::class)->toText($field, (string) $file->id);

        $this->assertSame('resume.pdf', $rendered);
    }

    public function test_renderer_resolves_multiple_file_answer_to_joined_filenames(): void
    {
        $type = $this->membershipType();
        $field = $this->fileField($type, ['multiple' => true]);
        $a = $this->storedFile('a.pdf', 'application/pdf');
        $b = $this->storedFile('b.pdf', 'application/pdf');

        $rendered = app(RegistrationFieldRenderer::class)
            ->toText($field, json_encode([$a->id, $b->id]));

        $this->assertSame('a.pdf, b.pdf', $rendered);
    }

    public function test_renderer_file_links_returns_signed_preview_and_download_urls(): void
    {
        $type = $this->membershipType();
        $field = $this->fileField($type);
        $file = $this->storedFile('id.jpg', 'image/jpeg');

        $links = app(RegistrationFieldRenderer::class)->fileLinks($field, (string) $file->id);

        $this->assertCount(1, $links);
        $this->assertSame('id.jpg', $links[0]['name']);
        $this->assertSame('image', $links[0]['kind']);

        $this->assertStringContainsString('/files/private/', $links[0]['download_url']);
        $this->assertStringContainsString('signature=', $links[0]['download_url']);
        $this->assertStringNotContainsString('preview=1', $links[0]['download_url']);

        $this->assertStringContainsString('preview=1', $links[0]['preview_url']);
        $this->assertStringContainsString('signature=', $links[0]['preview_url']);
    }

    public function test_renderer_file_links_is_empty_for_non_file_field(): void
    {
        $type = $this->membershipType();
        $field = RegistrationField::create([
            'code' => 'note',
            'field_type' => RegistrationField::TYPE_TEXT,
            'label_en' => 'Note',
            'order_index' => 2,
            'is_active' => true,
        ]);

        $this->assertSame([], app(RegistrationFieldRenderer::class)->fileLinks($field, '5'));
    }
}
