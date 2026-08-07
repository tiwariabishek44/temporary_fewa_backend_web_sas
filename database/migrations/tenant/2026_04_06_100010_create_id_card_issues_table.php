<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('id_card_issues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('template_id')->constrained('id_card_templates')->cascadeOnDelete();
            $table->enum('recipient_type', ['member', 'board_member', 'founding_member']);
            $table->unsignedBigInteger('recipient_id');
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('serial', 120)->unique();
            $table->json('payload_json')->nullable();
            $table->enum('status', ['draft', 'generated'])->default('draft');
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('back_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->boolean('visible_to_member')->default(true);
            $table->timestamp('render_started_at')->nullable();
            $table->timestamp('render_completed_at')->nullable();
            $table->text('render_error')->nullable();
            $table->timestamps();

            $table->index('template_id');
            $table->index(['recipient_type', 'recipient_id']);
            $table->index('status');
            $table->index('issued_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('id_card_issues');
    }
};
