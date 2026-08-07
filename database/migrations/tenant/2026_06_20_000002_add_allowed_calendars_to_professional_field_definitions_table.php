<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('professional_field_definitions', function (Blueprint $table) {
            $table->json('allowed_calendars')->nullable()->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('professional_field_definitions', function (Blueprint $table) {
            $table->dropColumn('allowed_calendars');
        });
    }
};
