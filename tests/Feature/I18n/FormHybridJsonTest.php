<?php

namespace Tests\Feature\I18n;

use App\Models\Form;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `forms` (the dynamic Forms-system
 * definition table). Bases: title, description, success_message. Mirrors the
 * `news`/`board_members` pilot. `forms` carried no suffix index, so there is no
 * index assertion (per "no speculative indexes on unindexed suffixes").
 */
class FormHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $form = Form::factory()->create([
            'title' => ['en' => 'Contact Us', 'ne' => 'सम्पर्क', 'ko' => '문의'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
            'success_message' => ['en' => 'Thanks'],
        ]);

        $this->assertDatabaseHas('forms', [
            'id' => $form->id,
            'title_en' => 'Contact Us',
            'title_ne' => 'सम्पर्क',
            'title_ko' => '문의',
            'description_en' => 'Desc EN',
            'success_message_en' => 'Thanks',
        ]);

        $fresh = $form->fresh();
        $this->assertSame('Contact Us', $fresh->title_en);
        $this->assertSame('विवरण', $fresh->description_ne);
        $this->assertSame('문의', $fresh->title_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $form = Form::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'description_en' => 'Legacy Desc',
        ]);

        $this->assertSame('Legacy Title', $form->title_en);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $form->translations('title'));

        $fresh = $form->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('Legacy Desc', $fresh->description_en);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $form = Form::factory()->create([
            'title' => ['en' => 'Survey', 'ne' => 'सर्वेक्षण'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('सर्वेक्षण', $form->localized('title'));
        // description has no `ne` -> falls back to `en`.
        $this->assertSame('Only EN', $form->localized('description'));

        App::setLocale('en');
        $this->assertSame('Survey', $form->localized('title'));
        $this->assertSame('सर्वेक्षण', $form->localized('title', 'ne'));
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        $form = Form::factory()->create([
            'title' => ['en' => 'Title EN', 'ne' => 'शीर्षक'],
            'description' => ['en' => 'Body EN', 'ne' => 'विवरण ने'],
        ]);

        $fresh = $form->fresh();
        $this->assertSame('Title EN', $fresh->title_en);
        $this->assertSame('शीर्षक', $fresh->title_ne);
        $this->assertSame('Body EN', $fresh->description_en);
        $this->assertSame('विवरण ने', $fresh->description_ne);

        // The model's own bilingual accessor keeps working off the generated cols.
        $this->assertSame('शीर्षक', $fresh->title('ne'));
        $this->assertSame('Title EN', $fresh->title('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $form = Form::factory()->create(['title' => ['en' => 'N', 'ne' => 'ने']]);

        $this->assertNull($form->fresh()->title_ko);

        $form->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $form->fresh()->title_ko);
        $this->assertSame('N', $form->fresh()->title_en);
    }

    public function test_staleness_read_contract_before_and_after_save(): void
    {
        $form = Form::factory()->create(['title' => ['en' => 'Old', 'ne' => 'पुरानो']]);
        $form = $form->fresh();

        $form->setTranslations('title', ['en' => 'New']);
        // Dirty JSON base -> suffix read reflects the NEW value BEFORE save.
        $this->assertSame('New', $form->title_en);

        $form->save();
        $form->refreshTranslatableSuffixes();
        $this->assertSame('New', $form->title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'title_en', 'title_ne', 'title_ko',
            'description_en', 'description_ne', 'description_ko',
            'success_message_en', 'success_message_ne', 'success_message_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $form = Form::factory()->create(['title_en' => 'Serialize me']);

        $array = $form->fresh()->toArray();
        foreach (['title', 'description', 'success_message'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        Form::factory()->create(['title' => ['ne' => 'नाम मात्र']]); // no 'en' for NOT NULL title
    }
}
