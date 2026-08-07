<?php

namespace Tests\Feature\Availability;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilitySchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_availability_tables_exist_with_key_columns(): void
    {
        $this->assertTrue(Schema::hasTable('availability_networks'));
        $this->assertTrue(Schema::hasColumns('availability_networks', [
            'slug', 'title_en', 'title_ne', 'description_en', 'status',
            'business_source', 'banner_file_id', 'settings', 'created_by', 'deleted_at',
        ]));

        $this->assertTrue(Schema::hasTable('availability_network_fields'));
        $this->assertTrue(Schema::hasColumns('availability_network_fields', [
            'network_id', 'key', 'type', 'label_en', 'options_json',
            'validation_json', 'settings_json', 'conditional_json', 'is_required', 'sort_order',
        ]));

        $this->assertTrue(Schema::hasTable('availability_submissions'));
        $this->assertTrue(Schema::hasColumns('availability_submissions', [
            'network_id', 'business_source', 'business_id', 'user_id', 'business_name',
            'province_id', 'district_id', 'local_level_id', 'is_available', 'custom_fields',
            'pending', 'status', 'is_published', 'submitted_at', 'approved_at', 'reject_reason',
        ]));

        $this->assertTrue(Schema::hasTable('availability_audit_logs'));
        $this->assertTrue(Schema::hasColumns('availability_audit_logs', [
            'network_id', 'submission_id', 'actor_type', 'actor_id', 'action', 'meta',
        ]));
    }
}
