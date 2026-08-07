<?php

namespace Tests\Feature\I18n;

use App\Models\Form;
use App\Models\FormField;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `form_fields` (dynamic Forms-system field
 * definitions). Bases: label, placeholder, help. No suffix index existed, so no
 * index assertion.
 */
class FormFieldHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeForm(): Form
    {
        return Form::factory()->create(['title' => ['en' => 'Parent form']]);
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $field = FormField::factory()->create([
            'form_id' => $this->makeForm()->id,
            'label' => ['en' => 'Full name', 'ne' => 'पूरा नाम', 'ko' => '이름'],
            'placeholder' => ['en' => 'Type here'],
            'help' => ['en' => 'Help EN', 'ne' => 'सहायता'],
        ]);

        $this->assertDatabaseHas('form_fields', [
            'id' => $field->id,
            'label_en' => 'Full name',
            'label_ne' => 'पूरा नाम',
            'label_ko' => '이름',
            'placeholder_en' => 'Type here',
            'help_ne' => 'सहायता',
        ]);

        $fresh = $field->fresh();
        $this->assertSame('Full name', $fresh->label_en);
        $this->assertSame('이름', $fresh->label_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $field = FormField::factory()->create([
            'form_id' => $this->makeForm()->id,
            'label_en' => 'Legacy label',
            'label_ne' => 'पुरानो',
            'help_en' => 'Legacy help',
        ]);

        $this->assertSame(['en' => 'Legacy label', 'ne' => 'पुरानो'], $field->translations('label'));

        $fresh = $field->fresh();
        $this->assertSame('Legacy label', $fresh->label_en);
        $this->assertSame('पुरानो', $fresh->label_ne);
        $this->assertSame('Legacy help', $fresh->help_en);
    }

    public function test_localized_helper_and_model_accessor(): void
    {
        $field = FormField::factory()->create([
            'form_id' => $this->makeForm()->id,
            'label' => ['en' => 'Email', 'ne' => 'इमेल'],
        ]);

        App::setLocale('ne');
        $this->assertSame('इमेल', $field->localized('label'));
        $this->assertSame('इमेल', $field->label('ne'));
        $this->assertSame('Email', $field->label('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $field = FormField::factory()->create([
            'form_id' => $this->makeForm()->id,
            'label' => ['en' => 'L', 'ne' => 'ल'],
        ]);

        $this->assertNull($field->fresh()->label_ko);
        $field->setTranslations('label', ['ko' => '서울'])->save();
        $this->assertSame('서울', $field->fresh()->label_ko);
        $this->assertSame('L', $field->fresh()->label_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'form_fields'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'label_en', 'label_ne', 'label_ko',
            'placeholder_en', 'placeholder_ne', 'placeholder_ko',
            'help_en', 'help_ne', 'help_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $field = FormField::factory()->create([
            'form_id' => $this->makeForm()->id,
            'label_en' => 'Serialize me',
        ]);

        $array = $field->fresh()->toArray();
        foreach (['label', 'placeholder', 'help'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertSame('Serialize me', $array['label_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        FormField::factory()->create([
            'form_id' => $this->makeForm()->id,
            'label' => ['ne' => 'लेबल मात्र'],
        ]);
    }
}
