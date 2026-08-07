<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('alerts_nationwide_opt_in')->default(true)->after('preferred_locale');
            $table->timestamp('alerts_mute_until')->nullable()->after('alerts_nationwide_opt_in');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['alerts_nationwide_opt_in', 'alerts_mute_until']);
        });
    }
};
