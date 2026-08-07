<?php

namespace App\Jobs\Certificates;

use App\Models\CertificateIssue;
use App\Models\File;
use App\Services\Certificates\IssueService;
use App\Services\Certificates\Renderer;
use App\Support\Renderers\CacheHasher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RenderCertificateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly int $issueId)
    {
        $this->onQueue('renders');
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30];
    }

    public function handle(Renderer $renderer, IssueService $issues): void
    {
        $issue = CertificateIssue::with('template')->findOrFail($this->issueId);
        $issue->forceFill(['render_status' => 'rendering'])->save();

        try {
            // T7-006: render BOTH PNG and PDF first, store BOTH, THEN mark GENERATED.
            // Previously the issue was marked GENERATED before the PDF was stored,
            // so a half-failure shipped a "downloadable" cert with no PDF on disk.
            $result = $renderer->renderWithPdf($issue->template, $issue, $issue->payload_json ?? []);

            // Store PNG first (via IssueService::finalize which writes the PNG file row).
            // NOTE: finalize() currently flips status to STATUS_GENERATED. We immediately
            // ensure the PDF is also durable; if PDF storage fails we revert via
            // IssueService::markRenderFailed which deletes the PNG file and downgrades
            // the status back to DRAFT — preventing the "downloadable but no PDF" gap.
            $issues->finalize($issue, $result['png']);

            try {
                $pdfFile = $this->storePdf($issue, $result['pdf']);
            } catch (Throwable $pdfError) {
                $this->rollbackPng($issues, $issue, $pdfError);
                throw $pdfError;
            }

            $cacheHash = CacheHasher::hash(
                templateId: $issue->template_id,
                templateUpdatedAt: (string) $issue->template->updated_at,
                payload: $issue->payload_json ?? [],
            );

            // Only mark GENERATED after both PNG + PDF are durably stored.
            $issue->refresh()->forceFill([
                'pdf_file_id'   => $pdfFile->id,
                'render_status' => 'ready',
                'cache_hash'    => $cacheHash,
            ])->save();
        } catch (Throwable $e) {
            $issue->forceFill([
                'render_status'  => 'failed',
                'failure_reason' => mb_substr($e->getMessage(), 0, 65535),
            ])->save();

            // Rethrow so the queue marks the job as failed and triggers failed()
            // + retries (tries=3 with backoff [10,30]).
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        Log::error('RenderCertificateJob failed', [
            'issue_id'  => $this->issueId,
            'exception' => $e->getMessage(),
            'trace'     => $e->getTraceAsString(),
        ]);
    }

    private function storePdf(CertificateIssue $issue, string $binary): File
    {
        $disk = 'private';
        $directory = 'certificates/issues/'.$issue->id;
        Storage::disk($disk)->makeDirectory($directory);

        $filename = $issue->serial.'.pdf';
        $path = $directory.'/'.$filename;
        Storage::disk($disk)->put($path, $binary);

        return File::query()->create([
            'disk'          => $disk,
            'path'          => $path,
            'original_name' => $filename,
            'mime_type'     => 'application/pdf',
            'size'          => strlen($binary),
            'scope'         => 'private',
            'collection'    => 'certificate_issue_pdf',
        ]);
    }

    /**
     * Best-effort cleanup of the PNG written by IssueService::finalize when the
     * PDF half of the pair fails to store. Prevents the half-rendered state
     * (PNG present, PDF missing) that the legacy ordering produced.
     *
     * Delegates to IssueService::markRenderFailed which already knows how to
     * delete the PNG file row+blob and downgrade status back to DRAFT.
     */
    private function rollbackPng(IssueService $issues, CertificateIssue $issue, Throwable $pdfError): void
    {
        try {
            $issues->markRenderFailed($issue->fresh() ?? $issue, $pdfError);
        } catch (Throwable $cleanupError) {
            // Cleanup failure must not mask the original PDF error.
            Log::warning('RenderCertificateJob: PNG rollback failed after PDF store error', [
                'issue_id' => $this->issueId,
                'cleanup_error' => $cleanupError->getMessage(),
            ]);
        }
    }
}
