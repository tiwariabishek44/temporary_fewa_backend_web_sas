<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public account/data removal requests inbox (Google Play data-deletion
 * compliance). Mirrors the contact_messages shape: a public form writes a row,
 * an admin actions it manually. `type` distinguishes the two public pages;
 * `matched_user_id` is a soft FK (no cascade) set when an admin resolves the
 * requester to a users row.
 *
 * status: pending|in_progress|completed|rejected
 * type:   account|data
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('removal_requests', function (Blueprint $table): void {
            $table->id();
            $table->enum('type', ['account', 'data']);
            $table->string('name', 160);
            $table->string('phone', 25);
            $table->string('email', 160)->nullable();
            $table->text('reason');
            $table->enum('status', ['pending', 'in_progress', 'completed', 'rejected'])->default('pending');
            $table->unsignedBigInteger('matched_user_id')->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamps();

            $table->index(['type', 'status'], 'removal_requests_type_status_idx');
            $table->index('phone', 'removal_requests_phone_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('removal_requests');
    }
};
