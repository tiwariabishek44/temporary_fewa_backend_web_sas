<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sub-Organizations P0 — per-tenant sub-org cap.
 *
 * `tenants.max_suborgs` is the ceiling on how many sub-orgs a tenant may
 * create. 0 (the default) means suborgs are disabled for the tenant — no
 * sub-org can be created until a superadmin raises the cap. Enforced at
 * suborg-create time (Task 10); nothing reads this column yet.
 *
 * `Tenant` uses stancl VirtualColumn, so this real column must also be
 * listed in Tenant::getCustomColumns() (done alongside this migration) —
 * otherwise VirtualColumn treats it as an unregistered attribute and
 * silently redirects reads/writes into the `data` JSON column instead of
 * this physical one.
 *
 * Lives on the CENTRAL connection, alongside the rest of the `tenants` table.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table): void {
            // 0 = suborgs disabled for this tenant (default).
            $table->unsignedInteger('max_suborgs')->default(0)->after('storage_used_bytes');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table): void {
            $table->dropColumn('max_suborgs');
        });
    }
};
