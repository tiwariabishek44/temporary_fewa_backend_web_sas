<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Page-header singleton: exactly one row per tenant (id=1) holding the
        // page-scope custom fields (intro title, subtitle, address, note, …).
        Schema::create('remittance_page', function (Blueprint $table) {
            $table->id();
            $table->json('custom_fields')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remittance_page');
    }
};
