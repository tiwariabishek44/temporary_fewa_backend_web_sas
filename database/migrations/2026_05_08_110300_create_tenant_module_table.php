<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('central')->create('tenant_module', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id', 64);
            $t->string('module_key', 64);
            $t->boolean('is_installed')->default(false);
            $t->boolean('is_locked_by_plan')->default(false);
            $t->timestamp('installed_at')->nullable();
            $t->timestamp('uninstalled_at')->nullable();
            $t->foreignId('installed_by_admin_user_id')->nullable();
            $t->json('install_metadata')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'module_key']);
            $t->index('module_key');
            $t->index(['tenant_id', 'is_installed']);
            $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_module');
    }
};
