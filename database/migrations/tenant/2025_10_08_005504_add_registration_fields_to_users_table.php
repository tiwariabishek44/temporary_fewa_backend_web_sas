<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone')->nullable()->unique()->after('preferred_locale');
            $table->string('store_name')->nullable()->after('phone');
            $table->string('store_address')->nullable()->after('store_name');
            $table->decimal('store_lat', 10, 7)->nullable()->after('store_address');
            $table->decimal('store_lng', 10, 7)->nullable()->after('store_lat');
            $table->timestamp('onboarded_at')->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_phone_unique');
            $table->dropColumn(['phone', 'store_name', 'store_address', 'store_lat', 'store_lng', 'onboarded_at']);
        });
    }
};
