<?php

namespace Tests\Unit\Registration;

use App\Models\RegistrationField;
use App\Support\Registration\FieldValidator;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS1 — the admin field-builder (MemberTypesTab) persists a `file` registration
 * field through FieldValidator. The validator must accept the file type and
 * persist its per-type settings (accept / max_kb / multiple) under `options`.
 */
class FieldValidatorFileTest extends TestCase
{
    use RefreshDatabase;

    public function test_file_type_persists_accept_max_kb_multiple_settings(): void
    {
        $payload = app(FieldValidator::class)->validate([
            'code' => 'applicant_photo',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Applicant Photo',
            'label_ne' => 'फोटो',
            'options' => [
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'max_kb' => 4096,
                'multiple' => true,
            ],
            'is_active' => true,
        ]);

        $this->assertSame(RegistrationField::TYPE_FILE, $payload['field_type']);
        $this->assertSame(['image/jpeg', 'image/png', 'application/pdf'], $payload['options']['accept']);
        $this->assertSame(4096, $payload['options']['max_kb']);
        $this->assertTrue($payload['options']['multiple']);
    }

    public function test_file_type_defaults_settings_when_omitted(): void
    {
        $payload = app(FieldValidator::class)->validate([
            'code' => 'doc',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Document',
            'is_active' => true,
        ]);

        // Defaults so a created file field is always usable.
        $this->assertIsArray($payload['options']['accept']);
        $this->assertNotEmpty($payload['options']['accept']);
        $this->assertGreaterThan(0, $payload['options']['max_kb']);
        $this->assertFalse($payload['options']['multiple']);
    }

    public function test_file_type_rejects_an_empty_accept_list(): void
    {
        $this->expectException(ValidationException::class);

        app(FieldValidator::class)->validate([
            'code' => 'doc',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Document',
            'options' => ['accept' => [], 'max_kb' => 1024, 'multiple' => false],
            'is_active' => true,
        ]);
    }

    public function test_file_is_an_accepted_field_type(): void
    {
        // Sanity: Rule::in(FIELD_TYPES) must allow 'file'.
        $payload = app(FieldValidator::class)->validate([
            'code' => 'doc2',
            'field_type' => 'file',
            'label_en' => 'Document 2',
            'is_active' => true,
        ]);

        $this->assertSame('file', $payload['field_type']);
    }
}
