<?php

namespace Tests\Feature\I18n;

use App\Models\PaymentMethod;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `payment_methods` (bases: name,
 * instructions). Parent of the already-converted `payment_method_accounts`.
 * `name_en` was NOT NULL, so a `name` base without an `en` value throws the
 * trait's clear guard exception.
 */
class PaymentMethodHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $method = PaymentMethod::create([
            'code' => 'm1',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name' => ['en' => 'Bank Deposit', 'ne' => 'बैंक जम्मा', 'ko' => '은행 입금'],
            'instructions' => ['en' => 'Upload slip', 'ne' => 'पर्चा अपलोड'],
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 1,
        ]);

        $this->assertDatabaseHas('payment_methods', [
            'id' => $method->id,
            'name_en' => 'Bank Deposit',
            'name_ne' => 'बैंक जम्मा',
            'name_ko' => '은행 입금',
            'instructions_en' => 'Upload slip',
            'instructions_ne' => 'पर्चा अपलोड',
        ]);

        $fresh = $method->fresh();
        $this->assertSame('Bank Deposit', $fresh->name_en);
        $this->assertSame('은행 입금', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $method = PaymentMethod::create([
            'code' => 'm2',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Legacy',
            'name_ne' => 'पुरानो',
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 1,
        ]);

        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $method->translations('name'));

        $fresh = $method->fresh();
        $this->assertSame('Legacy', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $method = PaymentMethod::create([
            'code' => 'm3',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name' => ['en' => 'English', 'ne' => 'नेपाली'],
            // instructions only has EN -> falls back to EN when NE requested.
            'instructions' => ['en' => 'Only EN'],
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 1,
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $method->localized('name'));
        $this->assertSame('Only EN', $method->localized('instructions'));

        App::setLocale('en');
        $this->assertSame('English', $method->localized('name'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $method = PaymentMethod::create([
            'code' => 'm4',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name' => ['en' => 'N'],
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 1,
        ]);

        $this->assertNull($method->fresh()->name_ko);

        $method->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $method->fresh()->name_ko);
        $this->assertSame('N', $method->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_methods'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'name_en', 'name_ne', 'name_ko',
            'instructions_en', 'instructions_ne', 'instructions_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_seeder_populates_generated_columns_via_model(): void
    {
        // PaymentMethodSeeder writes the method through the Eloquent model
        // (updateOrCreate with `_en`/`_ne` keys), which the trait routes into the
        // canonical JSON base. This asserts the generated suffix columns materialise.
        (new PaymentMethodSeeder)->run();

        $this->assertDatabaseHas('payment_methods', [
            'code' => 'manual_slip',
            'name_en' => 'Manual Bank Deposit',
            'name_ne' => 'म्यानुअल बैंक जम्मा',
        ]);
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $method = PaymentMethod::create([
            'code' => 'm5',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name' => ['en' => 'Serialize me'],
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 1,
        ]);

        $array = $method->fresh()->toArray();
        foreach (['name', 'instructions'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        PaymentMethod::create([
            'code' => 'm6',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name' => ['ne' => 'नाम मात्र'],
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 1,
        ]);
    }
}
