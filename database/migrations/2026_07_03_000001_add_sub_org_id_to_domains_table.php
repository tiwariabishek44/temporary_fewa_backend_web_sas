<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sub-Organizations P0 — central host -> (tenant, sub_org) map.
 *
 * `domains.sub_org_id` is a soft, nullable pointer from a central `domains`
 * row to a row in the OWNING TENANT's `sub_orgs` table (tenant-DB resource).
 * It is intentionally NOT a foreign key: `sub_orgs` lives in a per-tenant
 * database while `domains` lives centrally, and cross-database FKs aren't
 * possible/portable here (same reason `domains.tenant_id` has no FK to a
 * `tenants` row either — see create_domains_table).
 *
 * Nullable because most domains map only to a tenant, not a sub-org: NULL
 * means "master host for the tenant" (today's behavior, unchanged). A
 * non-null value means the host should resolve to that specific sub-org
 * within the tenant. Nothing reads this column yet — Task 9's host-resolution
 * middleware is the first consumer.
 *
 * Lives on the CENTRAL connection, alongside the rest of the `domains` table.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->table('domains', function (Blueprint $table): void {
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('tenant_id');
            $table->index('sub_org_id');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('domains', function (Blueprint $table): void {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn('sub_org_id');
        });
    }
};
