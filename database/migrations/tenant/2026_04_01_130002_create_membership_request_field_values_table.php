<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_request_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_request_id')->constrained('membership_requests')->cascadeOnDelete();
            $table->foreignId('registration_field_id')->constrained('registration_fields')->cascadeOnDelete();
            // Stores all types as text; JSON-encoded for checkbox multi-values
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['membership_request_id', 'registration_field_id'], 'mr_field_val_unique');
            $table->index('registration_field_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_request_field_values');
    }
};
