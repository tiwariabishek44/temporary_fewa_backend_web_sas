<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (Schema::hasColumn('payments', 'method')) {
                $table->dropColumn('method');
            }
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->string('method', 50)->after('payment_method_id');

            if (! Schema::hasColumn('payments', 'review_channel')) {
                $table->string('review_channel')->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (Schema::hasColumn('payments', 'review_channel')) {
                $table->dropColumn('review_channel');
            }

            if (Schema::hasColumn('payments', 'method')) {
                $table->dropColumn('method');
            }
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->enum('method', ['manual_slip', 'gateway'])->after('payment_method_id');
        });
    }
};
