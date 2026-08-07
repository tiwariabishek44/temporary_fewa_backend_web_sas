<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remittance_entries', function (Blueprint $table) {
            $table->id();
            $table->json('custom_fields')->nullable(); // {key: value} keyed by entry-scope field definition key
            $table->boolean('is_example')->default(false)->index(); // seeded demo rows, easy to find/delete
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remittance_entries');
    }
};
