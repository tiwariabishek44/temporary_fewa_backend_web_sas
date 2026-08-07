<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_tracking_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_message_id')
                ->constrained('mail_messages')
                ->cascadeOnDelete();
            $table->enum('event_type', ['open', 'click']);
            $table->text('url')->nullable(); // For click events
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['mail_message_id', 'event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_tracking_events');
    }
};
