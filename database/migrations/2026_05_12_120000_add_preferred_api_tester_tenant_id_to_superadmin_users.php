<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->table('superadmin_users', function (Blueprint $table) {
            $table->string('preferred_api_tester_tenant_id')->nullable()->after('is_active');
            $table->foreign('preferred_api_tester_tenant_id')
                ->references('id')->on('tenants')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('superadmin_users', function (Blueprint $table) {
            $table->dropForeign(['preferred_api_tester_tenant_id']);
            $table->dropColumn('preferred_api_tester_tenant_id');
        });
    }
};
