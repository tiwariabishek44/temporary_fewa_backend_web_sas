<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('adr_report_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adr_report_id')->constrained('adr_reports')->cascadeOnDelete();
            $table->foreignId('admin_user_id')->constrained('admin_users')->restrictOnDelete();
            $table->text('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['adr_report_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adr_report_feedback');
    }
};
