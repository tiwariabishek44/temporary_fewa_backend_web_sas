<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_users', function (Blueprint $table): void {
            // null = master admin (spans all suborgs); set = scoped to one suborg
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('admin_users', function (Blueprint $table): void {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn('sub_org_id');
        });
    }
};
