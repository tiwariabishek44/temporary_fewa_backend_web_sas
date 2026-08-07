<?php

namespace Tests\Feature\IdCards;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Services\IdCards\Renderer;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RenderIdCardJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_transitions_pending_issue_to_ready_with_cache_hash(): void
    {
        // T5-003: fake the private disk so the IssueService->finalize() writes
        // hit an in-memory disk, not real storage/app/private/.
        Storage::fake('private');

        $template = IdCardTemplate::factory()->create([
            'layout_key' => 'horizontal-photo-left',
        ]);
        $member = Member::factory()->create();

        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'render_status' => 'pending',
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'payload_json' => ['name' => 'Alice', 'member_code' => 'M-001'],
        ]);

        // Mock the Renderer so we don't need SVG layouts to exist yet.
        $rendererMock = Mockery::mock(Renderer::class);
        $rendererMock->shouldReceive('render')
            ->once()
            ->andReturn(['front' => "\x89PNG\r\n\x1a\n", 'back' => null]);
        $this->instance(Renderer::class, $rendererMock);

        RenderIdCardJob::dispatchSync($issue->id);

        $issue->refresh();
        $this->assertSame('ready', $issue->render_status);
        $this->assertNotEmpty($issue->cache_hash);
        $this->assertSame(64, strlen($issue->cache_hash));  // sha256 hex
    }

    public function test_job_records_failure_reason_when_renderer_throws(): void
    {
        // Renderer now falls back on unknown layout_key (defense in depth),
        // so we mock it to throw a synthetic failure and verify the job
        // surfaces it as render_status=failed with a populated reason.
        Storage::fake('private');

        $rendererMock = Mockery::mock(Renderer::class);
        $rendererMock->shouldReceive('render')
            ->once()
            ->andThrow(new \RuntimeException('synthetic renderer failure'));
        $this->instance(Renderer::class, $rendererMock);

        $template = IdCardTemplate::factory()->create();
        $member = Member::factory()->create();
        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'render_status' => 'pending',
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'payload_json' => ['name' => 'Alice'],
        ]);

        RenderIdCardJob::dispatchSync($issue->id);

        $issue->refresh();
        $this->assertSame('failed', $issue->render_status);
        $this->assertNotEmpty($issue->failure_reason);
    }
}
