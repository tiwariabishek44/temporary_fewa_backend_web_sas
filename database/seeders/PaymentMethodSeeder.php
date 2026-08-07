<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PaymentMethodSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $method = PaymentMethod::query()->updateOrCreate(
            ['code' => 'manual_slip'],
            [
                'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
                'name_en' => 'Manual Bank Deposit',
                'name_ne' => 'म्यानुअल बैंक जम्मा',
                'instructions_en' => 'Upload the bank deposit slip or transfer confirmation. Finance will review within 1-2 business days.',
                'instructions_ne' => 'बैंक जम्मा पर्चा वा ट्रान्सफर प्रमाण अपलोड गर्नुहोस्। वित्त टोलीले १-२ कार्यदिनमा समीक्षा गर्नेछ।',
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 1,
            ]
        );

        if ($method && Schema::hasTable('payment_method_accounts')) {
            // Layer B (dynamic i18n): `account_name`/`bank_name`/`branch`/
            // `instructions` are now canonical JSON columns; the `_en`/`_ne`/`_ko`
            // suffix columns are STORED generated (read-only) columns. This raw
            // query-builder write BYPASSES the model + HasTranslatableJson trait,
            // so it MUST write the JSON base columns directly, never a suffix.
            DB::table('payment_method_accounts')->updateOrInsert(
                [
                    'payment_method_id' => $method->id,
                    'label' => 'Primary Bank Account',
                ],
                [
                    'account_name' => json_encode([
                        'en' => 'Fewa Organization Management System',
                        'ne' => 'फेवा संगठन व्यवस्थापन प्रणाली',
                    ], JSON_UNESCAPED_UNICODE),
                    'account_number' => '001234567890123',
                    'bank_name' => json_encode([
                        'en' => 'Nepal Bank',
                        'ne' => 'नेपाल बैंक',
                    ], JSON_UNESCAPED_UNICODE),
                    'branch' => json_encode([
                        'en' => 'Kathmandu',
                        'ne' => 'काठमाडौं',
                    ], JSON_UNESCAPED_UNICODE),
                    'instructions' => json_encode([
                        'en' => 'Transfer the total invoice amount and include the invoice number in remarks.',
                        'ne' => 'इनभ्वाइस नम्बर टिपोटमा राखेर कुल रकम ट्रान्सफर गर्नुहोस्।',
                    ], JSON_UNESCAPED_UNICODE),
                    'is_active' => true,
                    'sort_order' => 1,
                ]
            );
        }
    }
}
