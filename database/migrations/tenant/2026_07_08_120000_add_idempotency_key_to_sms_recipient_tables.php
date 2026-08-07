<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a per-recipient `idempotency_key` to the two SMS delivery tables so a
 * re-queued send reuses the SAME Idempotency-Key against the Fewatech Teams
 * API and never double-charges the wallet.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sms_batch_recipients') && ! Schema::hasColumn('sms_batch_recipients', 'idempotency_key')) {
            Schema::table('sms_batch_recipients', function (Blueprint $table): void {
                $table->uuid('idempotency_key')->nullable()->after('status');
            });
        }

        if (Schema::hasTable('notification_recipients') && ! Schema::hasColumn('notification_recipients', 'idempotency_key')) {
            Schema::table('notification_recipients', function (Blueprint $table): void {
                $table->uuid('idempotency_key')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sms_batch_recipients') && Schema::hasColumn('sms_batch_recipients', 'idempotency_key')) {
            Schema::table('sms_batch_recipients', function (Blueprint $table): void {
                $table->dropColumn('idempotency_key');
            });
        }

        if (Schema::hasTable('notification_recipients') && Schema::hasColumn('notification_recipients', 'idempotency_key')) {
            Schema::table('notification_recipients', function (Blueprint $table): void {
                $table->dropColumn('idempotency_key');
            });
        }
    }
};
