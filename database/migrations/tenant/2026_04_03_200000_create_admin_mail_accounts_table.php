<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_mail_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')
                ->unique()
                ->constrained('admin_users')
                ->cascadeOnDelete();
            $table->string('display_name')->nullable();
            $table->string('email_address');

            // SMTP configuration
            $table->string('smtp_host');
            $table->unsignedSmallInteger('smtp_port')->default(587);
            $table->enum('smtp_encryption', ['tls', 'ssl', 'none'])->default('tls');
            $table->string('smtp_username');
            $table->text('smtp_password'); // Encrypted via model cast

            // IMAP configuration
            $table->string('imap_host');
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->enum('imap_encryption', ['ssl', 'tls', 'none'])->default('ssl');
            $table->string('imap_username');
            $table->text('imap_password'); // Encrypted via model cast

            $table->boolean('is_verified')->default(false);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index('email_address');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_mail_accounts');
    }
};
