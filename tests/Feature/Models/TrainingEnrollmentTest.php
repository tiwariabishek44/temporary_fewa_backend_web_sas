<?php

namespace Tests\Feature\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_training_enrollments_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('training_enrollments'));

        foreach ([
            'id', 'training_id', 'user_id', 'member_id',
            'enrolled_at', 'completed_at', 'certificate_issue_id',
            'created_at', 'updated_at',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('training_enrollments', $column),
                "training_enrollments.$column missing"
            );
        }
    }

    public function test_training_id_and_user_id_are_unique_together(): void
    {
        $indexes = collect(DB::select("SHOW INDEX FROM training_enrollments"))
            ->where('Non_unique', 0)
            ->groupBy('Key_name')
            ->map(fn ($rows) => $rows->pluck('Column_name')->all())
            ->values()
            ->all();

        $this->assertContains(['training_id', 'user_id'], $indexes);
    }

    public function test_factory_creates_an_enrollment(): void
    {
        $enrollment = \App\Models\TrainingEnrollment::factory()->create();

        $this->assertNotNull($enrollment->training_id);
        $this->assertNotNull($enrollment->user_id);
        $this->assertNotNull($enrollment->enrolled_at);
        $this->assertNull($enrollment->completed_at);
    }

    public function test_completed_state_sets_completed_at(): void
    {
        $enrollment = \App\Models\TrainingEnrollment::factory()->completed()->create();
        $this->assertNotNull($enrollment->completed_at);
    }
}
