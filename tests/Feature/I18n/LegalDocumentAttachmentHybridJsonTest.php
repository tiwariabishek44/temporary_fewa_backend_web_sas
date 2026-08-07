<?php

namespace Tests\Feature\I18n;

use App\Models\File;
use App\Models\LegalDocument;
use App\Models\LegalDocumentAttachment;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `legal_document_attachments` (Batch C4, child repeater of
 * LegalDocument). Single base: caption (VARCHAR, both NULL — captions optional).
 * No NOT NULL base, so the NULL-caption case exercises the null-safe generated
 * expression (a present-but-null JSON key must extract to SQL NULL, never the
 * literal string 'null'). KO is not surfaced in the parent editor's attachment
 * repeater (EN/NE only); it is still storable via setTranslations / the JSON base.
 */
class LegalDocumentAttachmentHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeAttachment(array $attrs = []): LegalDocumentAttachment
    {
        return LegalDocumentAttachment::create(array_merge([
            'legal_document_id' => LegalDocument::factory()->create()->id,
            'file_id' => File::factory()->create()->id,
            'order_index' => 0,
        ], $attrs));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $attachment = $this->makeAttachment([
            'caption' => ['en' => 'Cap EN', 'ne' => 'क्याप्सन', 'ko' => '캡션'],
        ]);

        $this->assertDatabaseHas('legal_document_attachments', [
            'id' => $attachment->id,
            'caption_en' => 'Cap EN',
            'caption_ne' => 'क्याप्सन',
            'caption_ko' => '캡션',
        ]);

        $fresh = $attachment->fresh();
        $this->assertSame('Cap EN', $fresh->caption_en);
        $this->assertSame('क्याप्सन', $fresh->caption_ne);
        $this->assertSame('캡션', $fresh->caption_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        // Mirrors the parent editor's attachment repeater, which persists
        // `caption_en` / `caption_ne` through the model — routed into the JSON base.
        $attachment = $this->makeAttachment([
            'caption_en' => 'Legacy Cap',
            'caption_ne' => 'पुरानो',
        ]);

        $this->assertSame(['en' => 'Legacy Cap', 'ne' => 'पुरानो'], $attachment->translations('caption'));

        $fresh = $attachment->fresh();
        $this->assertSame('Legacy Cap', $fresh->caption_en);
        $this->assertSame('पुरानो', $fresh->caption_ne);
    }

    public function test_localized_caption_resolves_locale_with_fallback(): void
    {
        $attachment = $this->makeAttachment([
            'caption' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('Only EN', $attachment->localized('caption'));
        $this->assertSame('Only EN', $attachment->localizedCaption('ne'));

        $bilingual = $this->makeAttachment(['caption' => ['en' => 'EN', 'ne' => 'ने']]);
        $this->assertSame('ने', $bilingual->localizedCaption('ne'));
        $this->assertSame('EN', $bilingual->localizedCaption('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $attachment = $this->makeAttachment(['caption' => ['en' => 'C', 'ne' => 'ने']]);

        $this->assertNull($attachment->fresh()->caption_ko);

        $attachment->setTranslations('caption', ['ko' => '서울'])->save();

        $this->assertSame('서울', $attachment->fresh()->caption_ko);
        // KO addition preserves the existing en/ne (suffix-merge semantics).
        $this->assertSame('C', $attachment->fresh()->caption_en);
        $this->assertSame('ने', $attachment->fresh()->caption_ne);
    }

    public function test_null_caption_extracts_to_sql_null_not_literal_string(): void
    {
        // No caption at all → both generated columns must be SQL NULL.
        $blank = $this->makeAttachment();
        $freshBlank = $blank->fresh();
        $this->assertNull($freshBlank->caption_en);
        $this->assertNull($freshBlank->caption_ne);
        $this->assertNull($freshBlank->localizedCaption('en'));

        // en present, ne absent → caption_ne must be SQL NULL (never 'null').
        $partial = $this->makeAttachment(['caption_en' => 'Has EN']);
        $freshPartial = $partial->fresh();
        $this->assertSame('Has EN', $freshPartial->caption_en);
        $this->assertNull($freshPartial->caption_ne, 'A missing ne key must extract to SQL NULL');

        // Prove at the raw DB level too (bypasses model accessors).
        $raw = DB::table('legal_document_attachments')->where('id', $partial->id)->first();
        $this->assertSame('Has EN', $raw->caption_en);
        $this->assertNull($raw->caption_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'legal_document_attachments'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['caption_en', 'caption_ne', 'caption_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $attachment = $this->makeAttachment(['caption_en' => 'Serialize me'])->fresh();

        $array = $attachment->toArray();
        $this->assertArrayNotHasKey('caption', $array, 'caption JSON base must be hidden from toArray()');
        $this->assertArrayHasKey('caption_en', $array);
        $this->assertSame('Serialize me', $array['caption_en']);
    }
}
