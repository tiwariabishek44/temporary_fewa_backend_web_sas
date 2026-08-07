<?php

namespace Tests\Unit\Services\Membership\Import;

use App\Models\AdminUser;
use App\Models\MembershipImportBatch;
use App\Services\Membership\Import\MemberImportService;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * A batch-level parse failure (missing/unreadable/unsupported source file)
 * used to leave the batch pinned at status='processing' forever, because the
 * exception escaped process() without touching the batch row. It must now mark
 * the batch 'failed' with the error recorded, then rethrow.
 */
class MemberImportParseFailureTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_source_file_marks_batch_failed(): void
    {
        Storage::fake('local');

        $admin = AdminUser::factory()->create();

        $batch = MembershipImportBatch::query()->create([
            'admin_user_id' => $admin->id,
            'source_filename' => 'missing.csv',
            'stored_disk' => 'local',
            // Deliberately never written to the fake disk.
            'stored_path' => 'imports/members/missing.csv',
            'status' => 'pending',
        ]);

        $service = app(MemberImportService::class);

        try {
            $service->process($batch);
            $this->fail('Expected the parse failure to propagate after recording it.');
        } catch (RuntimeException) {
            // Expected — process() rethrows so the queued job is marked failed too.
        }

        $batch->refresh();

        $this->assertSame('failed', $batch->status);
        $this->assertNotNull($batch->processed_at);
        $this->assertIsArray($batch->error_report);
        $this->assertArrayHasKey('message', $batch->error_report);
    }
}
