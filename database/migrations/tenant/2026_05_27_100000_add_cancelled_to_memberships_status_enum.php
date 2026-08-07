<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE memberships MODIFY COLUMN status ENUM('pending','active','expired','suspended','cancelled') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        DB::table('memberships')->where('status', 'cancelled')->update(['status' => 'expired']);

        DB::statement("ALTER TABLE memberships MODIFY COLUMN status ENUM('pending','active','expired','suspended') NOT NULL DEFAULT 'pending'");
    }
};
