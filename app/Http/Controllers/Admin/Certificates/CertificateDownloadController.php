<?php

namespace App\Http\Controllers\Admin\Certificates;

use App\Http\Controllers\Concerns\StreamsFilesToZip;
use App\Http\Controllers\Controller;
use App\Models\CertificateIssue;
use App\Models\File;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class CertificateDownloadController extends Controller
{
    use StreamsFilesToZip;

    public function __invoke(CertificateIssue $issue): Response|StreamedResponse
    {
        $file = $issue->file;

        if (! $file) {
            abort(404);
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            abort(404);
        }

        $filename = sprintf('%s.png', $issue->serial);

        return $disk->download($file->path, $filename);
    }

    public function downloadPdf(CertificateIssue $issue): StreamedResponse
    {
        abort_unless($issue->render_status === 'ready' && $issue->pdf_file_id, 404);

        $file = File::findOrFail($issue->pdf_file_id);
        $disk = Storage::disk($file->disk);

        abort_unless($disk->exists($file->path), 404);

        return $disk->download(
            $file->path,
            $issue->serial.'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * Serve the rendered PNG inline (Content-Disposition: inline) so it can
     * be used directly as an <img src="..."> in the preview modal and as
     * per-row thumbnails in the issues list — without forcing a download
     * dialog every time the page is rendered.
     */
    public function view(CertificateIssue $issue): Response|StreamedResponse
    {
        $file = $issue->file;

        if (! $file) {
            abort(404);
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            abort(404);
        }

        return $disk->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime_type ?: 'image/png',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Bulk zip of the selected READY certificates' PNG + PDF files.
     *
     * Relocated here from CertificateGenerator::bulkDownloadZip() (a Livewire action)
     * to fix the same production OOM the ID-card bulk download had, on TWO fronts:
     *  1. Livewire 3's SupportFileDownloads reads any StreamedResponse/BinaryFileResponse
     *     a component action returns FULLY into memory (base64-encoded) to smuggle it
     *     through the AJAX cycle; and
     *  2. the old body zipped via addFromString(Storage::get()), holding every
     *     selected PNG+PDF in memory at once.
     * The Livewire component now only validates the selection and redirects here; this
     * controller streams each file into the archive from disk via addFile (see
     * StreamsFilesToZip), so only one file's bytes are ever in flight and the response
     * streams straight through PHP-FPM.
     *
     * Accepts issue ids via `?ids[]=1&ids[]=2...` (GET). Behind
     * `admin.permission:certificates.generate` — the SAME permission the per-issue
     * certificate download routes require (an admin bulk action, not attacker input).
     */
    public function bulkDownload(Request $request): Response|StreamedResponse|BinaryFileResponse
    {
        $ids = collect((array) $request->query('ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            abort(404);
        }

        $issues = CertificateIssue::query()
            ->with('file')
            ->whereIn('id', $ids)
            ->where('render_status', 'ready')
            ->get();

        if ($issues->isEmpty()) {
            abort(404);
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'certs-').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($zipPath);
            abort(500, 'Could not create archive.');
        }

        // See IdCardDownloadController::bulkDownload for the try/finally rationale:
        // non-local temp copies are always unlinked, and the on-disk zip is unlinked
        // on any non-success exit — only the successful deleteFileAfterSend keeps it.
        $tempFiles = [];
        $streamed = false;

        try {
            $added = 0;

            foreach ($issues as $issue) {
                if ($issue->file) {
                    $absolute = $this->localPathForZip($issue->file, $tempFiles);

                    if ($absolute !== null) {
                        $zip->addFile($absolute, $issue->serial.'.png');
                        $added++;
                    }
                }

                if ($issue->pdf_file_id) {
                    $pdfFile = File::query()->find($issue->pdf_file_id);

                    if ($pdfFile) {
                        $absolute = $this->localPathForZip($pdfFile, $tempFiles);

                        if ($absolute !== null) {
                            $zip->addFile($absolute, $issue->serial.'.pdf');
                            $added++;
                        }
                    }
                }
            }

            $zip->close();

            if ($added === 0) {
                abort(404);
            }

            $filename = 'certificates-'.now()->format('Y-m-d-His').'.zip';

            $response = response()->download($zipPath, $filename)->deleteFileAfterSend(true);
            $streamed = true;

            return $response;
        } finally {
            foreach ($tempFiles as $tempFile) {
                @unlink($tempFile);
            }

            if (! $streamed) {
                @unlink($zipPath);
            }
        }
    }
}
