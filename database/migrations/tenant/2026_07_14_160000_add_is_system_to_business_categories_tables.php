<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Medicine Catalog v2 §6.1 — trade roles ride on the EXISTING business-category
 * tables; `is_system` marks the four FIXED, undeletable trade roles
 * (Manufacturer, Importer, Wholesaler/Supplier, Retailer) plus the permanent
 * `others` fallback.
 *
 * Applied to BOTH directory tables: NCDA runs a fork (`ncda_business_*`) and the
 * generic module (`business_*`) is live for other tenants. This migration is
 * SCHEMA ONLY and defaults to false, so no existing category on any tenant
 * changes behaviour. The trade-role ROWS are seeded separately, and only for
 * tenants that install the `medicines` module (NCDA-only, `only_tenants`), so
 * non-NCDA directories are untouched.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private array $tables = ['business_categories', 'ncda_business_categories'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'is_system')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t): void {
                $t->boolean('is_system')->default(false)->index();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'is_system')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t): void {
                $t->dropColumn('is_system');
            });
        }
    }
};
