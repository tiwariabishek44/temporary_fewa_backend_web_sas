<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('central')->statement(
            "ALTER TABLE tenants MODIFY COLUMN status "
            ."ENUM('active','suspended','trial','pending_deletion','provisioning') "
            ."NOT NULL DEFAULT 'trial'"
        );
    }

    public function down(): void
    {
        // Any rows still mid-provision can't represent themselves in the old
        // enum; mark them for cleanup so the ALTER doesn't truncate silently.
        DB::connection('central')->table('tenants')
            ->where('status', 'provisioning')
            ->update(['status' => 'pending_deletion']);

        DB::connection('central')->statement(
            "ALTER TABLE tenants MODIFY COLUMN status "
            ."ENUM('active','suspended','trial','pending_deletion') "
            ."NOT NULL DEFAULT 'trial'"
        );
    }
};
