<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_requests', function (Blueprint $table) {
            $table->timestamp('grace_expires_at')->nullable()->after('awaiting_payment_at');
            $table->unsignedBigInteger('payment_slip_file_id')->nullable()->after('grace_expires_at');

            $table->index('grace_expires_at');
            $table->foreign('payment_slip_file_id')->references('id')->on('files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('membership_requests', function (Blueprint $table) {
            $table->dropForeign(['payment_slip_file_id']);
            $table->dropIndex(['grace_expires_at']);
            $table->dropColumn(['grace_expires_at', 'payment_slip_file_id']);
        });
    }
};
