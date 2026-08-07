<?php

namespace Tests\Feature\I18n;

use App\Models\LoanNotificationRule;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `loan_notification_rules` (base: label).
 *
 * The create migration seeds 7 default reminder rows on the plain columns, then
 * the conversion migration backfills them into the `label` JSON — so this suite
 * also proves the migrated legacy data still reads byte-identically.
 */
class LoanNotificationRuleHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $rule = LoanNotificationRule::create([
            'stage_key' => 'custom_stage',
            'label' => ['en' => 'Due in 2 days', 'ne' => '२ दिनमा बाँकी', 'ko' => '2일 남음'],
            'offset_days' => -2,
        ]);

        $this->assertDatabaseHas('loan_notification_rules', [
            'id' => $rule->id,
            'label_en' => 'Due in 2 days',
            'label_ne' => '२ दिनमा बाँकी',
            'label_ko' => '2일 남음',
        ]);

        $fresh = $rule->fresh();
        $this->assertSame('Due in 2 days', $fresh->label_en);
        $this->assertSame('२ दिनमा बाँकी', $fresh->label_ne);
        $this->assertSame('2일 남음', $fresh->label_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $rule = LoanNotificationRule::create([
            'stage_key' => 'legacy_stage',
            'label_en' => 'Overdue 10 days',
            'label_ne' => '१० दिन ढिला',
            'offset_days' => 10,
        ]);

        $this->assertSame('Overdue 10 days', $rule->label_en);
        $this->assertSame(['en' => 'Overdue 10 days', 'ne' => '१० दिन ढिला'], $rule->translations('label'));

        $fresh = $rule->fresh();
        $this->assertSame('Overdue 10 days', $fresh->label_en);
        $this->assertSame('१० दिन ढिला', $fresh->label_ne);
    }

    public function test_seeded_default_rows_migrated_byte_identical(): void
    {
        // The create migration seeds these on the plain columns; the conversion
        // migration backfills them into JSON. en/ne must be unchanged.
        $rule = LoanNotificationRule::query()->where('stage_key', 'due_today')->firstOrFail();
        $this->assertSame('Due today', $rule->label_en);
        $this->assertSame('आज बाँकी', $rule->label_ne);
        $this->assertNull($rule->label_ko);
    }

    public function test_localized_helper_resolves_with_fallback(): void
    {
        $rule = LoanNotificationRule::create(['stage_key' => 'loc', 'label' => ['en' => 'On due', 'ne' => 'आज'], 'offset_days' => 0]);

        App::setLocale('ne');
        $this->assertSame('आज', $rule->localized('label'));
        App::setLocale('en');
        $this->assertSame('On due', $rule->localized('label'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $rule = LoanNotificationRule::create(['stage_key' => 'ko', 'label' => ['en' => 'Late', 'ne' => 'ढिला'], 'offset_days' => 5]);

        $this->assertNull($rule->fresh()->label_ko);
        $rule->setTranslations('label', ['ko' => '지연'])->save();
        $this->assertSame('지연', $rule->fresh()->label_ko);
        $this->assertSame('Late', $rule->fresh()->label_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loan_notification_rules'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['label_en', 'label_ne', 'label_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_not_null_base_without_en_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        LoanNotificationRule::create(['stage_key' => 'no_en', 'label' => ['ne' => 'ने मात्र'], 'offset_days' => 0]);
    }
}
