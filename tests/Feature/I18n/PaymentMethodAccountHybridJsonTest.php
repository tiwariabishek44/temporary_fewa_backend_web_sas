<?php

namespace Tests\Feature\I18n;

use App\Models\PaymentMethod;
use App\Models\PaymentMethodAccount;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `payment_method_accounts` (bases:
 * account_name, bank_name, branch, instructions). Mirrors the `news` pilot. All
 * bases are nullable labels (low churn), so there is no NOT NULL guard.
 */
class PaymentMethodAccountHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function method(): PaymentMethod
    {
        return PaymentMethod::create([
            'code' => 'm_'.uniqid(),
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
        ]);
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $account = PaymentMethodAccount::create([
            'payment_method_id' => $this->method()->id,
            'label' => 'Primary',
            'account_name' => ['en' => 'Acct EN', 'ne' => 'खाता', 'ko' => '계정'],
            'bank_name' => ['en' => 'Bank EN', 'ne' => 'बैंक'],
            'branch' => ['en' => 'Branch EN'],
            'instructions' => ['en' => 'Do this', 'ne' => 'यो गर्नुहोस्'],
        ]);

        $this->assertDatabaseHas('payment_method_accounts', [
            'id' => $account->id,
            'account_name_en' => 'Acct EN',
            'account_name_ne' => 'खाता',
            'account_name_ko' => '계정',
            'bank_name_en' => 'Bank EN',
            'instructions_en' => 'Do this',
        ]);

        $fresh = $account->fresh();
        $this->assertSame('Acct EN', $fresh->account_name_en);
        $this->assertSame('खाता', $fresh->account_name_ne);
        $this->assertSame('계정', $fresh->account_name_ko);
        $this->assertSame('यो गर्नुहोस्', $fresh->instructions_ne);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $account = PaymentMethodAccount::create([
            'payment_method_id' => $this->method()->id,
            'label' => 'L',
            'account_name_en' => 'Legacy Acct',
            'account_name_ne' => 'पुरानो',
            'bank_name_en' => 'Legacy Bank',
        ]);

        $this->assertSame('Legacy Acct', $account->account_name_en);
        $this->assertSame(['en' => 'Legacy Acct', 'ne' => 'पुरानो'], $account->translations('account_name'));

        $fresh = $account->fresh();
        $this->assertSame('Legacy Acct', $fresh->account_name_en);
        $this->assertSame('पुरानो', $fresh->account_name_ne);
        $this->assertSame('Legacy Bank', $fresh->bank_name_en);
    }

    public function test_suffix_write_merges_and_preserves_other_locale(): void
    {
        // The admin PaymentMethodForm writes only `_en` account fields via the
        // trait's suffix router, which MERGES into the JSON base — an existing
        // `ne` value (e.g. from the seeder) must be preserved on an EN-only edit.
        $account = PaymentMethodAccount::create([
            'payment_method_id' => $this->method()->id,
            'label' => 'L',
            'account_name' => ['en' => 'Old EN', 'ne' => 'नेपाली खाता'],
        ]);

        $reloaded = $account->fresh();
        $reloaded->account_name_en = 'New EN';
        $reloaded->save();

        $this->assertSame('New EN', $reloaded->fresh()->account_name_en);
        $this->assertSame('नेपाली खाता', $reloaded->fresh()->account_name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $account = PaymentMethodAccount::create([
            'payment_method_id' => $this->method()->id,
            'label' => 'L',
            'account_name' => ['en' => 'English', 'ne' => 'नेपाली'],
            'bank_name' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $account->localized('account_name'));
        $this->assertSame('Only EN', $account->localized('bank_name'));

        App::setLocale('en');
        $this->assertSame('English', $account->localized('account_name'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $account = PaymentMethodAccount::create([
            'payment_method_id' => $this->method()->id,
            'label' => 'L',
            'account_name' => ['en' => 'A', 'ne' => 'ने'],
        ]);

        $this->assertNull($account->fresh()->account_name_ko);

        $account->setTranslations('account_name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $account->fresh()->account_name_ko);
        $this->assertSame('A', $account->fresh()->account_name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_method_accounts'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'account_name_en', 'account_name_ne', 'account_name_ko',
            'bank_name_en', 'bank_name_ne', 'bank_name_ko',
            'branch_en', 'branch_ne', 'branch_ko',
            'instructions_en', 'instructions_ne', 'instructions_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_seeder_raw_writer_populates_generated_columns(): void
    {
        // The PaymentMethodSeeder uses a raw DB::table()->updateOrInsert that
        // BYPASSES the model + trait; it must write the JSON base columns. This
        // asserts the generated suffix columns materialise from that raw write.
        (new PaymentMethodSeeder)->run();

        $this->assertDatabaseHas('payment_method_accounts', [
            'label' => 'Primary Bank Account',
            'account_name_en' => 'Fewa Organization Management System',
            'account_name_ne' => 'फेवा संगठन व्यवस्थापन प्रणाली',
            'bank_name_en' => 'Nepal Bank',
            'branch_en' => 'Kathmandu',
        ]);
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $account = PaymentMethodAccount::create([
            'payment_method_id' => $this->method()->id,
            'label' => 'L',
            'account_name' => ['en' => 'Serialize me'],
        ]);

        $array = $account->fresh()->toArray();
        foreach (['account_name', 'bank_name', 'branch', 'instructions'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('account_name_en', $array);
        $this->assertSame('Serialize me', $array['account_name_en']);
    }
}
