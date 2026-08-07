<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Expand the action enum on tenant_secret_audits to include
        // 'tester_credentials_seeded' (emitted by TesterCredentialSeeder when
        // a superadmin seeds tester users into an arbitrary tenant from the
        // API tester UI). Mirrors the prior rotate-action expansion.
        DB::connection('central')->statement(
            "ALTER TABLE tenant_secret_audits MODIFY COLUMN action ENUM(".
            "'create','update','delete','purge','read','tester_credentials_rotated','tester_credentials_seeded') NOT NULL"
        );
    }

    public function down(): void
    {
        // Best-effort revert: drops the new value. Existing rows using the
        // dropped value would need to be migrated first; in practice this
        // table has no seeded-action rows when rolling back to prior schema.
        DB::connection('central')->statement(
            "ALTER TABLE tenant_secret_audits MODIFY COLUMN action ENUM(".
            "'create','update','delete','purge','read','tester_credentials_rotated') NOT NULL"
        );
    }
};
