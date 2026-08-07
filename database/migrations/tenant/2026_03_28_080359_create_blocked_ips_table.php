<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_ips', function (Blueprint $table) {
            $table->id();
            $table->string('ip_address', 45)->index();
            $table->enum('reason', ['threshold_5', 'threshold_10']);
            $table->enum('guard', ['admin', 'web'])->default('admin');
            $table->unsignedInteger('attempt_count');
            $table->dateTime('blocked_at');
            $table->dateTime('expires_at')->nullable()->index();
            $table->dateTime('unblocked_at')->nullable();
            $table->foreignId('unblocked_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ip_address', 'guard']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_ips');
    }
};
