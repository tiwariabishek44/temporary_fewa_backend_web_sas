<?php

namespace Tests\Feature\BusinessDirectory;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Asserts the Phase 1 schema changes for the business directory
 * public-discovery feature are applied to the tenant DB.
 */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_listings_has_new_audit_columns(): void
    {
        $this->assertTrue(Schema::hasColumn('business_listings', 'submitted_at'));
        $this->assertTrue(Schema::hasColumn('business_listings', 'approved_at'));
        $this->assertTrue(Schema::hasColumn('business_listings', 'approved_by'));
        $this->assertTrue(Schema::hasColumn('business_listings', 'rejected_at'));
        $this->assertTrue(Schema::hasColumn('business_listings', 'rejected_by'));
        $this->assertTrue(Schema::hasColumn('business_listings', 'reject_reason'));
    }

    public function test_business_listings_dropped_legacy_columns(): void
    {
        $this->assertFalse(Schema::hasColumn('business_listings', 'owner_name'));
        $this->assertFalse(Schema::hasColumn('business_listings', 'phone_secondary'));
        $this->assertFalse(Schema::hasColumn('business_listings', 'email'));
        $this->assertFalse(Schema::hasColumn('business_listings', 'details_en'));
        $this->assertFalse(Schema::hasColumn('business_listings', 'details_ne'));
        $this->assertFalse(Schema::hasColumn('business_listings', 'address_line'));
        $this->assertFalse(Schema::hasColumn('business_listings', 'banner_path'));
        $this->assertFalse(Schema::hasColumn('business_listings', 'profile_path'));
    }

    public function test_business_listings_has_unique_user_id_index(): void
    {
        $database = DB::connection()->getDatabaseName();
        $row = DB::selectOne(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
               AND INDEX_NAME = ? AND NON_UNIQUE = 0 LIMIT 1',
            [$database, 'business_listings', 'biz_listings_user_unique']
        );

        $this->assertNotNull($row, 'Expected unique index biz_listings_user_unique to exist on business_listings');
    }

    public function test_business_listings_status_enum_accepts_new_values(): void
    {
        $database = DB::connection()->getDatabaseName();
        $row = DB::selectOne(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$database, 'business_listings', 'status']
        );

        $this->assertNotNull($row);
        $columnType = strtolower($row->COLUMN_TYPE);
        $this->assertStringContainsString("'pending'", $columnType);
        $this->assertStringContainsString("'active'", $columnType);
        $this->assertStringContainsString("'rejected'", $columnType);
        $this->assertStringContainsString("'unlisted'", $columnType);
    }

    public function test_business_listing_field_definitions_type_enum_widened(): void
    {
        $database = DB::connection()->getDatabaseName();
        $row = DB::selectOne(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$database, 'business_listing_field_definitions', 'type']
        );

        $this->assertNotNull($row);
        $columnType = strtolower($row->COLUMN_TYPE);
        foreach (['text', 'email', 'number', 'select', 'image', 'url', 'textarea', 'phone'] as $type) {
            $this->assertStringContainsString("'{$type}'", $columnType);
        }
    }

    public function test_business_directory_audit_logs_action_enum_widened(): void
    {
        $database = DB::connection()->getDatabaseName();
        $row = DB::selectOne(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$database, 'business_directory_audit_logs', 'action']
        );

        $this->assertNotNull($row);
        $columnType = strtolower($row->COLUMN_TYPE);
        foreach (['unlisted', 'relisted', 'submitted', 'approved', 'rejected', 'member_edited', 'member_resubmitted'] as $action) {
            $this->assertStringContainsString("'{$action}'", $columnType);
        }
    }
}
