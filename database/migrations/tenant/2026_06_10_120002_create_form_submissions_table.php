<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('respondent_phone')->nullable();
            $table->string('respondent_name')->nullable();
            // source of truth: {field_key: value} (file -> files.id/array; location -> {province_id,district_id,local_level_id})
            $table->json('answers');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->dateTime('submitted_at');
            $table->timestamps();

            $table->foreign('member_id')->references('id')->on('members')->nullOnDelete();
            $table->index(['form_id', 'submitted_at']);
            $table->index(['form_id', 'respondent_phone']);
            $table->index('member_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submissions');
    }
};
