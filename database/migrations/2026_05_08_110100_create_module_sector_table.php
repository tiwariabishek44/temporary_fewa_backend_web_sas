<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('module_sector', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sector_id')->constrained()->cascadeOnDelete();
            $t->string('module_key', 64);
            $t->boolean('override_default_install')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
            $t->unique(['sector_id', 'module_key']);
            $t->index('module_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_sector');
    }
};
