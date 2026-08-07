<?php

namespace Tests\Feature\I18n;

use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateField;
use App\Services\Certificates\TemplateService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `certificate_template_fields` (bases:
 * label, placeholder). These feed the PDF certificate renderer, which reads
 * `$field->label_ne`/`label_en` — now STORED generated columns, so rendering is
 * unchanged for en/ne. Both bases are nullable (no NOT NULL guard).
 */
class CertificateTemplateFieldHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function template(): CertificateTemplate
    {
        return CertificateTemplate::factory()->create();
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $field = CertificateTemplateField::create([
            'template_id' => $this->template()->id,
            'key' => 'entity_name',
            'label' => ['en' => 'Name', 'ne' => 'नाम', 'ko' => '이름'],
            'placeholder' => ['en' => '...', 'ne' => '.....'],
            'type' => CertificateTemplateField::TYPE_TEXT_LINE,
            'is_required' => true,
            'order_index' => 1,
        ]);

        $this->assertDatabaseHas('certificate_template_fields', [
            'id' => $field->id,
            'label_en' => 'Name',
            'label_ne' => 'नाम',
            'label_ko' => '이름',
            'placeholder_en' => '...',
            'placeholder_ne' => '.....',
        ]);

        $fresh = $field->fresh();
        $this->assertSame('Name', $fresh->label_en);
        $this->assertSame('이름', $fresh->label_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $field = CertificateTemplateField::create([
            'template_id' => $this->template()->id,
            'key' => 'addr',
            'label_en' => 'Address',
            'label_ne' => 'ठेगाना',
            'type' => CertificateTemplateField::TYPE_TEXT_LINE,
            'order_index' => 2,
        ]);

        $this->assertSame(['en' => 'Address', 'ne' => 'ठेगाना'], $field->translations('label'));
        $this->assertSame('ठेगाना', $field->fresh()->label_ne);
    }

    public function test_sync_fields_write_path_routes_into_json(): void
    {
        // The certificate designer persists fields through TemplateService::syncFields,
        // which uses the Eloquent model (updateOrCreate) — the trait routes the
        // `_en`/`_ne` payload keys into the canonical JSON bases.
        $template = $this->template();

        app(TemplateService::class)->syncFields($template, [
            [
                'key' => 'proprietor',
                'label_en' => 'Proprietor',
                'label_ne' => 'प्रोप्राइटर',
                'placeholder_ne' => '......',
                'type' => CertificateTemplateField::TYPE_TEXT_LINE,
                'is_required' => true,
                'order_index' => 1,
            ],
        ]);

        $this->assertDatabaseHas('certificate_template_fields', [
            'template_id' => $template->id,
            'key' => 'proprietor',
            'label_en' => 'Proprietor',
            'label_ne' => 'प्रोप्राइटर',
            'placeholder_ne' => '......',
        ]);
    }

    public function test_renderer_read_path_falls_back_ne_to_en_to_key(): void
    {
        // Mirrors Renderer::... `$field->label_ne ?: $field->label_en ?: $field->key`.
        $field = CertificateTemplateField::create([
            'template_id' => $this->template()->id,
            'key' => 'en_only',
            'label' => ['en' => 'English Label'],
            'type' => CertificateTemplateField::TYPE_TEXT_LINE,
            'order_index' => 3,
        ])->fresh();

        $resolved = $field->label_ne ?: $field->label_en ?: $field->key;
        $this->assertSame('English Label', $resolved);

        // localized() honours the requested locale + fallback chain too.
        App::setLocale('ne');
        $this->assertSame('English Label', $field->localized('label'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $field = CertificateTemplateField::create([
            'template_id' => $this->template()->id,
            'key' => 'ko_field',
            'label' => ['en' => 'L'],
            'type' => CertificateTemplateField::TYPE_TEXT_LINE,
            'order_index' => 4,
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
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificate_template_fields'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'label_en', 'label_ne', 'label_ko',
            'placeholder_en', 'placeholder_ne', 'placeholder_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $field = CertificateTemplateField::create([
            'template_id' => $this->template()->id,
            'key' => 'serialize',
            'label' => ['en' => 'Serialize me'],
            'type' => CertificateTemplateField::TYPE_TEXT_LINE,
            'order_index' => 5,
        ]);

        $array = $field->fresh()->toArray();
        foreach (['label', 'placeholder'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('label_en', $array);
        $this->assertSame('Serialize me', $array['label_en']);
    }
}
