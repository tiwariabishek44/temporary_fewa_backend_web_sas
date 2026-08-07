<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Seed new settings with defaults that match current behaviour (no breaking change)
        $settings = [
            ['key' => 'membership.requires_payment', 'value_bool' => true],
            ['key' => 'membership.requires_approval', 'value_bool' => true],
            ['key' => 'membership.has_types', 'value_bool' => true],
            ['key' => 'membership.grace_period_days', 'value_int' => 7],
            ['key' => 'membership.payment_methods', 'value_json' => ['manual_slip']],
        ];

        foreach ($settings as $setting) {
            AppSetting::firstOrCreate(
                ['key' => $setting['key']],
                collect($setting)->except('key')->toArray()
            );
        }

        // Create the hidden default MembershipType for no-types mode.
        // NOTE: raw query-builder (not the MembershipType model) on purpose — at
        // this migration's point in history the table still has plain `name_en`/
        // `name_ne` columns. The later P3 hybrid-i18n conversion turns those into
        // STORED generated columns fed by a `name` JSON base, at which point the
        // model routes `name_en` writes into that JSON; using the model here would
        // try to write a `name` column that does not yet exist.
        $defaultTypeId = DB::table('membership_types')->where('code_numeric', '_DF_')->value('id');

        if ($defaultTypeId === null) {
            $defaultTypeId = DB::table('membership_types')->insertGetId([
                'code_numeric' => '_DF_',
                'name_en' => 'Default',
                'name_ne' => 'पूर्वनिर्धारित',
                'default_renewal_charge' => 0,
                'period_months' => 12,
                'order_index' => 0,
                'is_active' => true,
                'is_lifetime' => false,
                'payment_mode' => 'free',
                'auto_approve' => false,
                'auto_renew_free' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        AppSetting::firstOrCreate(
            ['key' => 'membership.default_type_id'],
            ['value_int' => $defaultTypeId]
        );
    }

    public function down(): void
    {
        AppSetting::whereIn('key', [
            'membership.requires_payment',
            'membership.requires_approval',
            'membership.has_types',
            'membership.grace_period_days',
            'membership.payment_methods',
            'membership.default_type_id',
        ])->delete();

        DB::table('membership_types')->where('code_numeric', '_DF_')->delete();
    }
};
