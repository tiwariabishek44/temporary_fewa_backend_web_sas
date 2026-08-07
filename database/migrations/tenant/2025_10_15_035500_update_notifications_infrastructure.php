<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_jobs', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_jobs', 'delivered_at')) {
                $table->dateTime('delivered_at')->nullable()->after('last_attempt_at');
            }

            if (! Schema::hasColumn('notification_jobs', 'error_code')) {
                $table->string('error_code', 100)->nullable()->after('delivered_at');
            }

            if (! Schema::hasColumn('notification_jobs', 'error_message')) {
                $table->text('error_message')->nullable()->after('error_code');
            }

            if (! Schema::hasColumn('notification_jobs', 'queued_by')) {
                $table->foreignId('queued_by')->nullable()->after('notification_id')->constrained('admin_users')->nullOnDelete();
            }

            $table->index('delivered_at');
        });

        DB::statement("ALTER TABLE notification_jobs MODIFY channel ENUM('in_app','push','sms','email')");

        if (! Schema::hasTable('notification_audiences')) {
            Schema::create('notification_audiences', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->json('filters');
                $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamps();
            });
        }

        Schema::table('notices', function (Blueprint $table): void {
            if (! Schema::hasColumn('notices', 'audience_id')) {
                $table->foreignId('audience_id')->nullable()->after('channel_mask')->constrained('notification_audiences')->nullOnDelete();
            }

            if (! Schema::hasColumn('notices', 'audience_snapshot')) {
                $table->json('audience_snapshot')->nullable()->after('audience_id');
            }

            if (! Schema::hasColumn('notices', 'send_email')) {
                $table->boolean('send_email')->default(false)->after('audience_snapshot');
            }
        });

        if (! Schema::hasTable('notification_recipients')) {
            Schema::create('notification_recipients', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('notification_id')->constrained('notifications')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('status', 20)->default('pending');
                $table->dateTime('queued_at')->nullable();
                $table->dateTime('delivered_at')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamps();

                $table->unique(['notification_id', 'user_id'], 'notification_recipient_unique');
                $table->index('status');
                $table->index('queued_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notification_recipients')) {
            Schema::drop('notification_recipients');
        }

        if (Schema::hasTable('notification_audiences')) {
            Schema::drop('notification_audiences');
        }

        Schema::table('notices', function (Blueprint $table): void {
            if (Schema::hasColumn('notices', 'send_email')) {
                $table->dropColumn('send_email');
            }

            if (Schema::hasColumn('notices', 'audience_snapshot')) {
                $table->dropColumn('audience_snapshot');
            }

            if (Schema::hasColumn('notices', 'audience_id')) {
                $table->dropForeign(['audience_id']);
                $table->dropColumn('audience_id');
            }
        });

        Schema::table('notification_jobs', function (Blueprint $table): void {
            if (Schema::hasColumn('notification_jobs', 'queued_by')) {
                $table->dropForeign(['queued_by']);
                $table->dropColumn('queued_by');
            }

            if (Schema::hasColumn('notification_jobs', 'error_message')) {
                $table->dropColumn('error_message');
            }

            if (Schema::hasColumn('notification_jobs', 'error_code')) {
                $table->dropColumn('error_code');
            }

            if (Schema::hasColumn('notification_jobs', 'delivered_at')) {
                $table->dropIndex(['delivered_at']);
                $table->dropColumn('delivered_at');
            }
        });

        DB::statement("ALTER TABLE notification_jobs MODIFY channel ENUM('in_app','push','sms')");
    }
};
