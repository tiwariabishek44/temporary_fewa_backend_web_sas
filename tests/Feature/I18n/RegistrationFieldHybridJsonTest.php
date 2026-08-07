<?php

namespace Tests\Feature\I18n;

use App\Models\RegistrationField;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `registration_fields` (membership
 * registration field definitions). Bases: label, placeholder, help_text.
 * No suffix index existed. `RegistrationField` has no factory, so rows are
 * created directly through the model (which is the real write path — the
 * superadmin MemberTypesTab uses `RegistrationField::create()`).
 */
class RegistrationFieldHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function create(array $attributes): RegistrationField
    {
        return RegistrationField::create(array_merge([
            'code' => 'field_'.(++$this->seq),
            'field_type' => RegistrationField::TYPE_TEXT,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $field = $this->create([
            'label' => ['en' => 'Full name', 'ne' => 'पूरा नाम', 'ko' => '이름'],
            'placeholder' => ['en' => 'Type here'],
            'help_text' => ['en' => 'Help EN', 'ne' => 'सहायता'],
        ]);

        $this->assertDatabaseHas('registration_fields', [
            'id' => $field->id,
            'label_en' => 'Full name',
            'label_ne' => 'पूरा नाम',
            'label_ko' => '이름',
            'placeholder_en' => 'Type here',
            'help_text_ne' => 'सहायता',
        ]);

        $fresh = $field->fresh();
        $this->assertSame('Full name', $fresh->label_en);
        $this->assertSame('이름', $fresh->label_ko);
        $this->assertSame('Help EN', $fresh->help_text_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $field = $this->create([
            'label_en' => 'Legacy label',
            'label_ne' => 'पुरानो',
            'help_text_en' => 'Legacy help',
        ]);

        $this->assertSame(['en' => 'Legacy label', 'ne' => 'पुरानो'], $field->translations('label'));

        $fresh = $field->fresh();
        $this->assertSame('Legacy label', $fresh->label_en);
        $this->assertSame('पुरानो', $fresh->label_ne);
        $this->assertSame('Legacy help', $fresh->help_text_en);
    }

    public function test_localized_helper_resolves_with_fallback(): void
    {
        $field = $this->create([
            'label' => ['en' => 'Email', 'ne' => 'इमेल'],
            'help_text' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('इमेल', $field->localized('label'));
        $this->assertSame('Only EN', $field->localized('help_text'));

        App::setLocale('en');
        $this->assertSame('Email', $field->localized('label'));
        $this->assertSame('इमेल', $field->localized('label', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $field = $this->create(['label' => ['en' => 'L', 'ne' => 'ल']]);

        $this->assertNull($field->fresh()->label_ko);
        $field->setTranslations('label', ['ko' => '서울'])->save();
        $this->assertSame('서울', $field->fresh()->label_ko);
        $this->assertSame('L', $field->fresh()->label_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'registration_fields'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'label_en', 'label_ne', 'label_ko',
            'placeholder_en', 'placeholder_ne', 'placeholder_ko',
            'help_text_en', 'help_text_ne', 'help_text_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $field = $this->create(['label_en' => 'Serialize me']);

        $array = $field->fresh()->toArray();
        foreach (['label', 'placeholder', 'help_text'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertSame('Serialize me', $array['label_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->create(['label' => ['ne' => 'लेबल मात्र']]);
    }
}
