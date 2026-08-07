<?php

namespace Tests\Feature\Models;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_training_categories_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('training_categories'));

        $expected = [
            'id', 'name_en', 'name_ne', 'slug',
            'description_en', 'description_ne',
            'order_index', 'is_active', 'created_at', 'updated_at',
        ];

        foreach ($expected as $column) {
            $this->assertTrue(
                Schema::hasColumn('training_categories', $column),
                "training_categories.$column missing"
            );
        }
    }
}
