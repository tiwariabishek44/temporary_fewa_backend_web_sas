<?php

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $data = [
            'billing.invoice_auto_due_days' => ['value_int' => 7],
            'media.profile_default_path' => ['value_string' => 'placeholders/samle-profile-picture.jpeg'],
        ];

        foreach ($data as $key => $values) {
            AppSetting::query()->updateOrCreate(['key' => $key], $values);
        }

        Settings::flushCache();
    }

    public function down(): void
    {
        AppSetting::query()
            ->whereIn('key', [
                'billing.invoice_auto_due_days',
                'media.profile_default_path',
            ])->delete();

        Settings::flushCache();
    }
};
