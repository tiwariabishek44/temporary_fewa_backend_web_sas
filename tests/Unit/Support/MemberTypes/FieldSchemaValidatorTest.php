<?php

namespace Tests\Unit\Support\MemberTypes;

use App\Support\MemberTypes\FieldSchemaValidator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Coverage for the curated field-schema validator/normalizer. It operates on
 * plain arrays (no DB, no Livewire) so the rules are exercised in isolation from
 * MemberTypesTab. Extends the framework TestCase because
 * ValidationException::withMessages() resolves the Translator via the container.
 */
class FieldSchemaValidatorTest extends TestCase
{
    private function validator(): FieldSchemaValidator
    {
        return new FieldSchemaValidator;
    }

    public function test_normalizes_a_valid_schema_with_sequential_order(): void
    {
        $schema = [
            [
                'slug' => 'full_name',
                'label_en' => 'Full Name',
                'label_ne' => 'पूरा नाम',
                'type' => 'text',
                'required' => true,
                'public_visible' => true,
                // Deliberately out-of-band order to prove it gets re-sequenced.
                'order' => 99,
                'options' => null,
            ],
            [
                'slug' => 'bio',
                'label_en' => 'Bio',
                'type' => 'richtext',
            ],
        ];

        $normalized = $this->validator()->validate($schema);

        $this->assertCount(2, $normalized);
        // Order is re-sequenced 0,1 in array order.
        $this->assertSame(0, $normalized[0]['order']);
        $this->assertSame(1, $normalized[1]['order']);
        // options is null for non-select.
        $this->assertNull($normalized[0]['options']);
        $this->assertNull($normalized[1]['options']);
        // Missing optional keys are filled with defaults.
        $this->assertSame('', $normalized[1]['label_ne']);
        $this->assertFalse($normalized[1]['required']);
        $this->assertFalse($normalized[1]['public_visible']);
        // Booleans coerced.
        $this->assertTrue($normalized[0]['required']);
    }

    public function test_select_field_options_are_preserved_and_normalized(): void
    {
        $schema = [
            [
                'slug' => 'grade',
                'label_en' => 'Grade',
                'type' => 'select',
                'options' => [
                    ['value' => 'a', 'label_en' => 'Grade A', 'label_ne' => 'श्रेणी A'],
                    ['value' => 'b', 'label_en' => 'Grade B'],
                ],
            ],
        ];

        $normalized = $this->validator()->validate($schema);

        $this->assertCount(2, $normalized[0]['options']);
        $this->assertSame('a', $normalized[0]['options'][0]['value']);
        $this->assertSame('Grade B', $normalized[0]['options'][1]['label_en']);
        $this->assertSame('', $normalized[0]['options'][1]['label_ne']);
    }

    public function test_empty_schema_is_allowed(): void
    {
        $this->assertSame([], $this->validator()->validate([]));
    }

    public function test_blank_slug_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->validator()->validate([
            ['slug' => '', 'label_en' => 'No Slug', 'type' => 'text'],
        ]);
    }

    public function test_non_snake_case_slug_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->validator()->validate([
            ['slug' => 'Full-Name', 'label_en' => 'Full Name', 'type' => 'text'],
        ]);
    }

    public function test_blank_label_en_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->validator()->validate([
            ['slug' => 'x', 'label_en' => '', 'type' => 'text'],
        ]);
    }

    public function test_type_outside_palette_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->validator()->validate([
            // file is NOT in the curated palette.
            ['slug' => 'doc', 'label_en' => 'Document', 'type' => 'file'],
        ]);
    }

    public function test_duplicate_slug_is_rejected(): void
    {
        try {
            $this->validator()->validate([
                ['slug' => 'name', 'label_en' => 'Name 1', 'type' => 'text'],
                ['slug' => 'name', 'label_en' => 'Name 2', 'type' => 'text'],
            ]);
            $this->fail('Expected duplicate slug to throw ValidationException.');
        } catch (ValidationException $e) {
            // The error is keyed to the offending (second) field's slug input.
            $this->assertArrayHasKey('fieldSchema.1.slug', $e->errors());
        }
    }

    public function test_select_with_no_options_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->validator()->validate([
            ['slug' => 'grade', 'label_en' => 'Grade', 'type' => 'select', 'options' => []],
        ]);
    }

    public function test_select_option_with_blank_value_is_rejected(): void
    {
        try {
            $this->validator()->validate([
                [
                    'slug' => 'grade',
                    'label_en' => 'Grade',
                    'type' => 'select',
                    'options' => [
                        ['value' => '', 'label_en' => 'Blank'],
                    ],
                ],
            ]);
            $this->fail('Expected blank option value to throw ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fieldSchema.0.options.0.value', $e->errors());
        }
    }
}
