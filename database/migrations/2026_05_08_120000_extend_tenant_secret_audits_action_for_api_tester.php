<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Expand the action enum on tenant_secret_audits to include
        // 'tester_credentials_rotated' (emitted by apis:rotate-test-credentials).
        DB::connection('central')->statement(
            "ALTER TABLE tenant_secret_audits MODIFY COLUMN action ENUM(".
            "'create','update','delete','purge','read','tester_credentials_rotated') NOT NULL"
        );
    }

    public function down(): void
    {
        // Best-effort revert: drops the new value. Existing rows using the
        // dropped value would need to be migrated first; in practice this
        // table has no rotation rows when rolling back to prior schema.
        DB::connection('central')->statement(
            "ALTER TABLE tenant_secret_audits MODIFY COLUMN action ENUM(".
            "'create','update','delete','purge','read') NOT NULL"
        );
    }
};
