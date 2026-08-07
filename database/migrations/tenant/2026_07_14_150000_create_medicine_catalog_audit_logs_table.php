<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit trail for every moderation transition in the medicine
 * catalog: brand submissions (Track C), company claims and medicine claims
 * (Track D). One table, discriminated by `subject_type` + `subject_id`, so the
 * Submissions/Claims admin queues can render a single unified history.
 *
 * Shape follows `availability_audit_logs` (actor_type + actor_id rather than
 * two nullable FK columns), because the actor may be a member (users) or an
 * admin (admin_users) and no single FK can cover both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicine_catalog_audit_logs', function (Blueprint $table) {
            $table->id();

            // What was acted on. subject_type: medicine|company_claim|medicine_claim
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('subject_id');

            // Who acted. actor_type: member|admin|system
            $table->string('actor_type', 20)->default('system');
            $table->unsignedBigInteger('actor_id')->nullable();

            // What happened: submitted|edited|approved|rejected|revoked|published
            $table->string('action', 30);
            $table->json('meta')->nullable();

            $table->timestamps();

            $table->index(['subject_type', 'subject_id'], 'med_catalog_audit_subject_idx');
            $table->index(['action', 'created_at'], 'med_catalog_audit_action_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_catalog_audit_logs');
    }
};
