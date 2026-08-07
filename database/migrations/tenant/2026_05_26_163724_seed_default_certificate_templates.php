<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill: every tenant should ship with the 5 preset certificate templates
 * available so the Certificate Generator UI is functional out-of-the-box.
 * NCDA was discovered to have 0 certificate_templates which left the dropdown
 * empty and every downstream feature (field form, generate button, recent
 * issues) inert.
 *
 * Idempotent: skips tenants that already have at least one cert template.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('certificate_templates') || ! Schema::hasTable('certificate_template_fields')) {
            return;
        }

        if (DB::table('certificate_templates')->exists()) {
            return; // tenant already configured
        }

        $now = now();

        $presets = [
            ['layout_key' => 'membership-certificate', 'name' => 'Membership Certificate', 'is_default' => true],
            ['layout_key' => 'training-completion',    'name' => 'Training Completion',    'is_default' => false],
            ['layout_key' => 'appreciation',           'name' => 'Appreciation',           'is_default' => false],
            ['layout_key' => 'award-of-excellence',    'name' => 'Award of Excellence',    'is_default' => false],
            ['layout_key' => 'renewal-confirmation',   'name' => 'Renewal Confirmation',   'is_default' => false],
        ];

        $defaultFields = [
            ['key' => 'entity_name',     'label_en' => 'Recipient name',         'label_ne' => 'प्राप्तकर्ताको नाम',  'placeholder_en' => 'Full name',           'placeholder_ne' => '.................................', 'type' => 'text_line', 'is_required' => true,  'order_index' => 1],
            ['key' => 'address',         'label_en' => 'Address',                'label_ne' => 'ठेगाना',              'placeholder_en' => 'City, Country',       'placeholder_ne' => '.................................', 'type' => 'text_line', 'is_required' => false, 'order_index' => 2],
            ['key' => 'proprietor_name', 'label_en' => 'Proprietor / Operator',  'label_ne' => 'प्रमुख संचालकको नाम',  'placeholder_en' => 'Authorised signatory', 'placeholder_ne' => '.................................', 'type' => 'text_line', 'is_required' => false, 'order_index' => 3],
            ['key' => 'issue_date',      'label_en' => 'Issue date',             'label_ne' => 'जारी मिति',           'placeholder_en' => null,                  'placeholder_ne' => null,                                 'type' => 'date',      'is_required' => true,  'order_index' => 4],
        ];

        DB::transaction(function () use ($presets, $defaultFields, $now): void {
            foreach ($presets as $preset) {
                $templateId = DB::table('certificate_templates')->insertGetId([
                    'name' => $preset['name'],
                    'slug' => $preset['layout_key'],
                    'layout_key' => $preset['layout_key'],
                    'source' => 'preset',
                    'is_default' => $preset['is_default'],
                    'width' => 1600,
                    'height' => 1200,
                    'options_json' => json_encode([
                        'background_color' => '#FFFFFF',
                        'border_color' => '#B08968',
                        'pattern_variant' => 'ribbon-crest',
                    ], JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach ($defaultFields as $field) {
                    DB::table('certificate_template_fields')->insert(array_merge($field, [
                        'template_id' => $templateId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));
                }
            }
        });
    }

    public function down(): void
    {
        // No-op: removing seeded templates would orphan any issues + UI state.
    }
};
