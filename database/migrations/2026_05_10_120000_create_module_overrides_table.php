<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_overrides', function (Blueprint $t) {
            $t->string('module_key', 64)->primary();
            $t->boolean('default_install');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_overrides');
    }
};
