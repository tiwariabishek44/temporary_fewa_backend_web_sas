<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loan_notification_rules')) {
            Schema::create('loan_notification_rules', function (Blueprint $table): void {
                $table->id();
                $table->string('stage_key', 80)->unique();   // slug, used in Notification.data->reminder_stage
                $table->string('label_en', 160);
                $table->string('label_ne', 160)->nullable();
                $table->smallInteger('offset_days');          // signed: -5 = 5 days before, 0 = on due day, +7 = 7 days after
                $table->unsignedSmallInteger('recurring_every_days')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('sort_order')->default(100);
                $table->timestamps();
            });
        }

        // Seed the default reminder set inline so behaviour matches the
        // previously hard-coded stages (5/3/1 days before, due day, 1/3 days
        // after, day 7 with weekly recurrence). Without this, the refactored
        // LoanReminderService returns 0 on every run → reminders silently
        // stop. Idempotent: each row is only inserted if its stage_key is
        // not already present.
        $defaults = [
            ['stage_key' => 'due_soon_5_days', 'label_en' => 'Due in 5 days',  'label_ne' => '५ दिनमा बाँकी',   'offset_days' => -5, 'recurring_every_days' => null, 'sort_order' => 10],
            ['stage_key' => 'due_soon_3_days', 'label_en' => 'Due in 3 days',  'label_ne' => '३ दिनमा बाँकी',   'offset_days' => -3, 'recurring_every_days' => null, 'sort_order' => 20],
            ['stage_key' => 'due_tomorrow',    'label_en' => 'Due tomorrow',   'label_ne' => 'भोलि बाँकी',       'offset_days' => -1, 'recurring_every_days' => null, 'sort_order' => 30],
            ['stage_key' => 'due_today',       'label_en' => 'Due today',      'label_ne' => 'आज बाँकी',        'offset_days' => 0,  'recurring_every_days' => null, 'sort_order' => 40],
            ['stage_key' => 'overdue_1_day',   'label_en' => '1 day overdue',  'label_ne' => '१ दिन ढिला',       'offset_days' => 1,  'recurring_every_days' => null, 'sort_order' => 50],
            ['stage_key' => 'overdue_3_days',  'label_en' => '3 days overdue', 'label_ne' => '३ दिन ढिला',       'offset_days' => 3,  'recurring_every_days' => null, 'sort_order' => 60],
            ['stage_key' => 'overdue_7_days',  'label_en' => '7 days overdue', 'label_ne' => '७ दिन ढिला',       'offset_days' => 7,  'recurring_every_days' => 7,    'sort_order' => 70],
        ];

        $now = now();
        foreach ($defaults as $rule) {
            $exists = DB::table('loan_notification_rules')->where('stage_key', $rule['stage_key'])->exists();
            if (! $exists) {
                DB::table('loan_notification_rules')->insert($rule + [
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_notification_rules');
    }
};
