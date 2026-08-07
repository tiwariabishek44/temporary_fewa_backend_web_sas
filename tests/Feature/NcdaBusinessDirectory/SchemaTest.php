<?php

namespace Tests\Feature\NcdaBusinessDirectory;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tables_and_key_columns_exist(): void
    {
        $this->assertTrue(Schema::hasTable('ncda_business_listings'));
        $this->assertTrue(Schema::hasColumns('ncda_business_listings', [
            'user_id', 'business_name', 'slug', 'phone_primary', 'province_id', 'district_id',
            'local_level_id', 'category_id', 'gps_lat', 'gps_lng', 'banner_path', 'profile_image_path',
            'status', 'submitted_at', 'approved_at', 'approved_by', 'rejected_at', 'rejected_by',
            'reject_reason', 'unlisted_at', 'unlisted_by', 'unlist_reason',
        ]));
        $this->assertTrue(Schema::hasTable('ncda_business_categories'));
        $this->assertTrue(Schema::hasTable('ncda_business_listing_field_definitions'));
        $this->assertTrue(Schema::hasColumns('ncda_business_listing_field_definitions', ['key', 'label_en', 'label_ne', 'type', 'is_required', 'is_public', 'options_json', 'sort_order', 'created_by']));
        $this->assertTrue(Schema::hasTable('ncda_business_listing_field_values'));
        $this->assertTrue(Schema::hasColumns('ncda_business_listing_field_values', ['listing_id', 'field_definition_id', 'value_text', 'value_number', 'value_image_path']));
        $this->assertTrue(Schema::hasTable('ncda_business_directory_audit_logs'));
        $this->assertTrue(Schema::hasColumns('ncda_business_directory_audit_logs', ['listing_id', 'actor_admin_id', 'actor_user_id', 'action', 'meta_json', 'created_at']));
    }
}
