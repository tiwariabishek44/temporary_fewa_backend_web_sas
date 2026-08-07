<?php

namespace Tests\Feature\MemberTypes;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberTypesSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_types_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('member_types'), 'member_types table should exist');

        $columns = [
            'id',
            'slug',
            'name_en',
            'name_ne',
            'mode',
            'membership_type_id',
            'icon',
            'color_token',
            'order_index',
            'is_active',
            'public_visible',
            'registration_open',
            'description_en',
            'description_ne',
            'field_schema',
            'created_by',
            'updated_by',
            'created_at',
            'updated_at',
        ];

        foreach ($columns as $column) {
            $this->assertTrue(
                Schema::hasColumn('member_types', $column),
                "member_types should have column: {$column}"
            );
        }
    }

    public function test_member_type_entries_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('member_type_entries'), 'member_type_entries table should exist');

        $columns = [
            'id',
            'member_type_id',
            'values',
            'photo_path',
            'photo_file_id',
            'member_id',
            'order_index',
            'publish_status',
            'published_at',
            'is_active',
            'created_by',
            'updated_by',
            'created_at',
            'updated_at',
        ];

        foreach ($columns as $column) {
            $this->assertTrue(
                Schema::hasColumn('member_type_entries', $column),
                "member_type_entries should have column: {$column}"
            );
        }
    }
}
