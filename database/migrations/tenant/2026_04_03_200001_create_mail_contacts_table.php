<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')
                ->constrained('admin_users')
                ->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('email');
            $table->enum('source', ['manual', 'auto'])->default('auto');
            $table->timestamps();

            $table->unique(['admin_user_id', 'email']);
            $table->index(['admin_user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_contacts');
    }
};
