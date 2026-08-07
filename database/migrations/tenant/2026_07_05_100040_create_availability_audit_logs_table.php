<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('network_id')->nullable()->index();
            $table->unsignedBigInteger('submission_id')->nullable()->index();
            $table->string('actor_type', 20)->default('system'); // member|admin|system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 30); // submit|edit|approve|reject|unpublish
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_audit_logs');
    }
};
