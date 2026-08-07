<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE business_directory_audit_logs MODIFY COLUMN action ENUM('unlisted','relisted','submitted','approved','rejected','member_edited','member_resubmitted','created_by_admin') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE business_directory_audit_logs MODIFY COLUMN action ENUM('unlisted','relisted','submitted','approved','rejected','member_edited','member_resubmitted') NOT NULL");
    }
};
