<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id', 255)->nullable()->unique()->after('email');
            $table->string('avatar_url', 500)->nullable()->after('google_id');
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
            $table->timestamp('profile_completed_at')->nullable()->after('onboarded_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'avatar_url', 'phone_verified_at', 'profile_completed_at']);
        });
    }
};
