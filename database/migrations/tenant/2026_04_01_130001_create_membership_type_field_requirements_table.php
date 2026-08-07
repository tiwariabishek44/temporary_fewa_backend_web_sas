<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_type_field_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_type_id')->constrained('membership_types')->cascadeOnDelete();
            $table->foreignId('registration_field_id')->constrained('registration_fields')->cascadeOnDelete();
            // requirement: required, optional, hidden
            $table->string('requirement', 20)->default('required');
            $table->unsignedInteger('order_override')->nullable();
            $table->timestamps();

            $table->unique(['membership_type_id', 'registration_field_id'], 'mt_field_req_unique');
            $table->index('registration_field_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_type_field_requirements');
    }
};
