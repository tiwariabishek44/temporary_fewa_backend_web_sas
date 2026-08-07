<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table): void {
            $table->unsignedInteger('width')->default(638)->change();
            $table->unsignedInteger('height')->default(1012)->change();
        });

        DB::statement('UPDATE id_card_templates SET width = 638, height = 1012 WHERE width = 1012 AND height = 638');
    }

    public function down(): void
    {
        Schema::table('id_card_templates', function (Blueprint $table): void {
            $table->unsignedInteger('width')->default(1012)->change();
            $table->unsignedInteger('height')->default(638)->change();
        });

        DB::statement('UPDATE id_card_templates SET width = 1012, height = 638 WHERE width = 638 AND height = 1012');
    }
};
