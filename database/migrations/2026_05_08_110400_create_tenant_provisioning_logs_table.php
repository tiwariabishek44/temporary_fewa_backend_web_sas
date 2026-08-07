<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('central')->create('tenant_provisioning_logs', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id', 64);
            $t->string('step', 64);
            $t->string('status', 16)->default('started');
            $t->text('message')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('started_at')->useCurrent();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'started_at']);
            $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_provisioning_logs');
    }
};
