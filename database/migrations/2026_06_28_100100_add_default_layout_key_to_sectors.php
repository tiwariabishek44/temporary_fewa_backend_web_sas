<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->table('sectors', function (Blueprint $table): void {
            $table->string('default_layout_key')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('sectors', function (Blueprint $table): void {
            $table->dropColumn('default_layout_key');
        });
    }
};
