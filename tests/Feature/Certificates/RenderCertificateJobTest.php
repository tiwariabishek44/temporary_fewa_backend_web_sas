<?php

namespace Tests\Feature\Certificates;

use App\Jobs\Certificates\RenderCertificateJob;
use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\Member;
use App\Services\Certificates\Renderer;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class RenderCertificateJobTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_job_produces_both_png_and_pdf_files(): void
    {
        // T5-003: fake the private disk so the job's Storage::put() calls
        // write to an in-memory disk, not real storage/app/private/.
        Storage::fake('private');

        $template = CertificateTemplate::factory()->create([
            'source'     => 'preset',
            'layout_key' => 'membership-certificate',
        ]);
        $member = Member::factory()->create();
        $issue = CertificateIssue::factory()->for($template, 'template')->create([
            'member_id'     => $member->id,
            'render_status' => 'pending',
            'payload_json'  => ['recipient_name' => 'Alice'],
        ]);

        // Mock the Renderer to avoid Blade view dependency on a layout that doesn't exist yet.
        $rendererMock = Mockery::mock(Renderer::class);
        $rendererMock->shouldReceive('renderWithPdf')
            ->once()
            ->andReturn(['png' => "\x89PNG\r\n\x1a\n", 'pdf' => '%PDF-1.4 stub']);
        $this->instance(Renderer::class, $rendererMock);

        RenderCertificateJob::dispatchSync($issue->id);

        $issue->refresh();
        $this->assertSame('ready', $issue->render_status);
        $this->assertNotNull($issue->file_id);
        $this->assertNotNull($issue->pdf_file_id);
        $this->assertNotEmpty($issue->cache_hash);
        $this->assertSame(64, strlen($issue->cache_hash));
    }
}
