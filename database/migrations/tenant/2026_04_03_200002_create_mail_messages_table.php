<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')
                ->constrained('admin_users')
                ->cascadeOnDelete();
            $table->enum('direction', ['sent', 'received', 'draft']);
            $table->string('message_id')->nullable(); // RFC Message-ID header
            $table->string('in_reply_to')->nullable(); // For threading
            $table->unsignedBigInteger('imap_uid')->nullable();
            $table->string('imap_folder')->nullable(); // e.g. INBOX, Sent
            $table->string('from_email');
            $table->string('from_name')->nullable();
            $table->json('to_json'); // [{email, name}]
            $table->json('cc_json')->nullable();
            $table->json('bcc_json')->nullable();
            $table->string('subject', 500)->nullable();
            $table->longText('body_html')->nullable();
            $table->longText('body_text')->nullable();
            $table->enum('status', ['draft', 'queued', 'sending', 'sent', 'failed'])->default('draft');
            $table->text('error_message')->nullable();
            $table->char('tracking_hash', 32)->nullable()->unique();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['admin_user_id', 'direction', 'created_at']);
            $table->index(['admin_user_id', 'imap_folder', 'imap_uid']);
            $table->index('message_id');
            $table->index('in_reply_to');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_messages');
    }
};
