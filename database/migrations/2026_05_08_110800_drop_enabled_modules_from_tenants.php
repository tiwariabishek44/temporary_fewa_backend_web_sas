<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $t) {
            $t->dropColumn('enabled_modules');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $t) {
            $t->json('enabled_modules')->nullable()->after('admin_name');
        });
    }
};
