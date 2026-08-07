<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_types', function (Blueprint $table) {
            $table->enum('payment_mode', ['free', 'paid', 'mixed'])
                ->default('paid')
                ->after('is_lifetime');
            $table->boolean('auto_approve')
                ->default(false)
                ->after('payment_mode');
            $table->boolean('auto_renew_free')
                ->default(true)
                ->after('auto_approve');
        });
    }

    public function down(): void
    {
        Schema::table('membership_types', function (Blueprint $table) {
            $table->dropColumn(['payment_mode', 'auto_approve', 'auto_renew_free']);
        });
    }
};
