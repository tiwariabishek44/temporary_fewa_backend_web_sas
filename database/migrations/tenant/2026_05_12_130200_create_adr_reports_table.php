<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('adr_reports', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_id', 20)->unique();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->enum('status', ['submitted', 'under_review', 'reviewed'])->default('submitted')->index();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();

            // Patient
            $table->string('patient_initials', 20);
            $table->unsignedSmallInteger('patient_age');
            $table->enum('patient_gender', ['male', 'female', 'other']);
            $table->decimal('patient_weight_kg', 5, 2)->nullable();

            // Drug
            $table->string('drug_name', 255);
            $table->string('drug_strength_dose', 120)->nullable();
            $table->string('drug_route', 60)->nullable();
            $table->date('therapy_from')->nullable();
            $table->date('therapy_to')->nullable();

            // Reaction
            $table->text('reaction_description');
            $table->date('reaction_onset_date')->nullable();
            $table->enum('seriousness', ['serious', 'non_serious']);
            $table->string('outcome', 60)->nullable();

            // Additional
            $table->text('other_medicines')->nullable();
            $table->text('medical_history')->nullable();
            $table->text('other_comments')->nullable();

            // Snapshot at submit time (audit-friendly)
            $table->string('pharmacy_name_snapshot', 255);
            $table->string('dda_license_snapshot', 64)->nullable();

            $table->timestamps();

            $table->index(['member_id', 'status', 'submitted_at']);
            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adr_reports');
    }
};
