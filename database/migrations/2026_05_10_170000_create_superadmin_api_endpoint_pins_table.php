<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Idempotent: an earlier deploy partially created the table but failed
        // on a too-long auto-generated unique index name. Drop and recreate
        // with explicit short names. The table is brand-new in this release
        // so there is no data to preserve.
        Schema::connection('central')->dropIfExists('superadmin_api_endpoint_pins');

        Schema::connection('central')->create('superadmin_api_endpoint_pins', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('superadmin_user_id')
                ->constrained('superadmin_users')
                ->cascadeOnDelete();
            $t->foreignId('api_endpoint_id')
                ->constrained('api_endpoints')
                ->cascadeOnDelete();
            $t->timestamps();

            $t->unique(['superadmin_user_id', 'api_endpoint_id'], 'sa_api_pins_user_endpoint_unique');
            $t->index(['superadmin_user_id', 'created_at'], 'sa_api_pins_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('superadmin_api_endpoint_pins');
    }
};
