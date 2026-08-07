<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('membership_renewal_queue')) {
            Schema::create('membership_renewal_queue', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
                $table->date('term_start');
                $table->date('term_end')->nullable();
                $table->timestamp('scheduled_for')->index();
                $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending')->index();
                $table->timestamp('processed_at')->nullable();
                $table->text('failure_reason')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_renewal_queue');
    }
};
