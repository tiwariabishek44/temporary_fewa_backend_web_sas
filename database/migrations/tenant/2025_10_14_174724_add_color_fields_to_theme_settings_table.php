<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Insert default theme color settings
        $defaultColors = [
            ['key' => 'theme.colors.primary', 'value_string' => '#3B82F6', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.secondary', 'value_string' => '#10B981', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.accent', 'value_string' => '#F59E0B', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.text', 'value_string' => '#1F2937', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.background', 'value_string' => '#FFFFFF', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.surface', 'value_string' => '#F8FAFC', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.border', 'value_string' => '#E2E8F0', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.text_muted', 'value_string' => '#475569', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.success', 'value_string' => '#10B981', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.warning', 'value_string' => '#F59E0B', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'theme.colors.danger', 'value_string' => '#EF4444', 'created_at' => now(), 'updated_at' => now()],
        ];

        foreach ($defaultColors as $color) {
            // Only insert if the key doesn't already exist
            DB::table('theme_settings')->insertOrIgnore($color);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove the color settings
        DB::table('theme_settings')->whereIn('key', [
            'theme.colors.primary',
            'theme.colors.secondary',
            'theme.colors.accent',
            'theme.colors.text',
            'theme.colors.background',
            'theme.colors.surface',
            'theme.colors.border',
            'theme.colors.text_muted',
            'theme.colors.success',
            'theme.colors.warning',
            'theme.colors.danger',
        ])->delete();
    }
};
