<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table) {
            $table->string('source', 16)->default('preset')->after('preset_key')->index();
            $table->string('layout_key', 64)->nullable()->after('source')->index();
        });
    }

    public function down(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropIndex(['layout_key']);
            $table->dropColumn(['source', 'layout_key']);
        });
    }
};
