<?php

namespace Database\Seeders;

use App\Models\LoanNotificationRule;
use Illuminate\Database\Seeder;

/**
 * Seeds the default reminder rule set — the same stages that were previously
 * hard-coded in LoanReminderService, so behaviour stays unchanged out of the
 * box. Admins can edit / disable / add via the admin CRUD.
 *
 * Idempotent (updateOrCreate keyed on stage_key).
 */
class LoanNotificationRuleSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            ['stage_key' => 'due_soon_5_days',  'label_en' => 'Due in 5 days',  'label_ne' => '५ दिनमा बाँकी',   'offset_days' => -5, 'recurring_every_days' => null, 'sort_order' => 10],
            ['stage_key' => 'due_soon_3_days',  'label_en' => 'Due in 3 days',  'label_ne' => '३ दिनमा बाँकी',   'offset_days' => -3, 'recurring_every_days' => null, 'sort_order' => 20],
            ['stage_key' => 'due_tomorrow',     'label_en' => 'Due tomorrow',   'label_ne' => 'भोलि बाँकी',       'offset_days' => -1, 'recurring_every_days' => null, 'sort_order' => 30],
            ['stage_key' => 'due_today',        'label_en' => 'Due today',      'label_ne' => 'आज बाँकी',        'offset_days' => 0,  'recurring_every_days' => null, 'sort_order' => 40],
            ['stage_key' => 'overdue_1_day',    'label_en' => '1 day overdue',  'label_ne' => '१ दिन ढिला',       'offset_days' => 1,  'recurring_every_days' => null, 'sort_order' => 50],
            ['stage_key' => 'overdue_3_days',   'label_en' => '3 days overdue', 'label_ne' => '३ दिन ढिला',       'offset_days' => 3,  'recurring_every_days' => null, 'sort_order' => 60],
            ['stage_key' => 'overdue_7_days',   'label_en' => '7 days overdue', 'label_ne' => '७ दिन ढिला',       'offset_days' => 7,  'recurring_every_days' => 7,    'sort_order' => 70],
        ];

        foreach ($rules as $rule) {
            // firstOrCreate (not updateOrCreate): seed defaults on first run but
            // never clobber admin-customised labels/offsets on re-run.
            LoanNotificationRule::query()->firstOrCreate(
                ['stage_key' => $rule['stage_key']],
                $rule + ['is_active' => true],
            );
        }
    }
}
