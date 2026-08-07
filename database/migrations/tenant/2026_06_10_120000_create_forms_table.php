<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title_en');
            $table->string('title_ne')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            // status enum: draft | published | closed (default draft)
            $table->string('status', 20)->default('draft')->index();
            $table->dateTime('opens_at')->nullable();
            $table->dateTime('closes_at')->nullable();
            $table->unsignedInteger('max_submissions')->nullable();
            // FK to form_fields.id added in 2026_06_10_120003 (circular dependency:
            // form_fields.form_id -> forms.id, so form_fields must exist first).
            $table->unsignedBigInteger('member_match_field_id')->nullable();
            $table->text('success_message_en')->nullable();
            $table->text('success_message_ne')->nullable();
            $table->json('notify_emails')->nullable();
            $table->json('settings')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('created_by')->references('id')->on('admin_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // This module owns all three tables; drop them here (FK-disabled) so the
        // teardown is robust even when rolled back out of sequence. The dedicated
        // down() methods in _120001/_120002/_120003 remain correct for a normal
        // sequential rollback — their dropIfExists calls are then harmless no-ops.
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('form_submissions');
        Schema::dropIfExists('form_fields');
        Schema::dropIfExists('forms');
        Schema::enableForeignKeyConstraints();
    }
};
