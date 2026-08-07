<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('failed_login_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('ip_address', 45)->index();
            $table->enum('guard', ['admin', 'web'])->default('admin');
            $table->string('username')->nullable();
            $table->text('user_agent')->nullable();
            $table->dateTime('attempted_at')->index();
            $table->timestamps();

            $table->index(['ip_address', 'guard', 'attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_login_attempts');
    }
};
