<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('preferred_locale', 5)->nullable()->after('password');
            $table->boolean('is_admin')->default(false)->after('preferred_locale');
            $table->boolean('is_member')->default(false)->after('is_admin');

            $table->index('is_admin');
            $table->index('is_member');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_admin']);
            $table->dropIndex(['is_member']);

            $table->dropColumn(['preferred_locale', 'is_admin', 'is_member']);
        });
    }
};
