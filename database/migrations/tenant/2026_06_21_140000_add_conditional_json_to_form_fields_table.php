<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Conditional (dynamic) field visibility. A single condition per field:
     *   { "source_key": "<other field key>", "operator": "filled"|"equals", "value": "<string, only for equals>" }
     * null = the field is always visible (today's behaviour).
     */
    public function up(): void
    {
        Schema::table('form_fields', function (Blueprint $table): void {
            $table->json('conditional_json')->nullable()->after('settings_json');
        });
    }

    public function down(): void
    {
        Schema::table('form_fields', function (Blueprint $table): void {
            $table->dropColumn('conditional_json');
        });
    }
};
