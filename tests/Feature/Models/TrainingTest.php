<?php

namespace Tests\Feature\Models;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingTest extends TestCase
{
    use RefreshDatabase;

    public function test_trainings_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('trainings'));

        $expected = [
            'id', 'training_category_id',
            'title_en', 'title_ne', 'slug',
            'summary_en', 'summary_ne',
            'description_en', 'description_ne',
            'cover_image_path',
            'access_tier', 'certificate_template_id',
            'is_published', 'published_at',
            'order_index', 'deleted_at',
            'created_at', 'updated_at',
        ];

        foreach ($expected as $column) {
            $this->assertTrue(
                Schema::hasColumn('trainings', $column),
                "trainings.$column missing"
            );
        }
    }

    public function test_factory_creates_a_published_training_with_category(): void
    {
        $training = \App\Models\Training::factory()->create();

        $this->assertNotNull($training->id);
        $this->assertNotNull($training->training_category_id);
        $this->assertContains($training->access_tier, ['public', 'registered', 'member']);
    }

    public function test_relations_resolve(): void
    {
        $training = \App\Models\Training::factory()->create();
        $this->assertInstanceOf(\App\Models\TrainingCategory::class, $training->category);
    }

    public function test_localized_title_and_summary(): void
    {
        $training = \App\Models\Training::factory()->create([
            'title_en' => 'Hello',
            'title_ne' => 'नमस्ते',
            'summary_en' => 'Intro',
            'summary_ne' => null,
        ]);

        $this->assertSame('Hello', $training->localizedTitle('en'));
        $this->assertSame('नमस्ते', $training->localizedTitle('ne'));
        $this->assertSame('Intro', $training->localizedSummary('ne'));
    }
}
