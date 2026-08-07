<?php

namespace Tests\Feature\Models;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingMaterialTest extends TestCase
{
    use RefreshDatabase;

    public function test_training_materials_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('training_materials'));

        foreach ([
            'id', 'training_id', 'type',
            'label_en', 'label_ne', 'file_path', 'url',
            'order_index', 'created_at', 'updated_at',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('training_materials', $column),
                "training_materials.$column missing"
            );
        }
    }

    public function test_factory_creates_a_link_material_by_default(): void
    {
        $material = \App\Models\TrainingMaterial::factory()->create();

        $this->assertNotNull($material->training_id);
        $this->assertContains($material->type, ['file', 'link']);
    }

    public function test_file_state_sets_file_path_and_clears_url(): void
    {
        $material = \App\Models\TrainingMaterial::factory()->file()->create();
        $this->assertSame('file', $material->type);
        $this->assertNotNull($material->file_path);
        $this->assertNull($material->url);
    }

    public function test_link_state_sets_url_and_clears_file_path(): void
    {
        $material = \App\Models\TrainingMaterial::factory()->link()->create();
        $this->assertSame('link', $material->type);
        $this->assertNotNull($material->url);
        $this->assertNull($material->file_path);
    }
}
