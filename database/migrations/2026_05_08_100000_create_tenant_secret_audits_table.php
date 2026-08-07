<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('central')->create('tenant_secret_audits', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('tenant_id')->index();
            $table->string('secret_key', 128);
            $table->enum('action', ['create', 'update', 'delete', 'purge', 'read']);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_type', 64)->nullable();
            $table->char('sha256_before', 64)->nullable();
            $table->char('sha256_after', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['actor_id', 'actor_type']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_secret_audits');
    }
};
