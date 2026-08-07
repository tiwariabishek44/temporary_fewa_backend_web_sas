<?php

namespace App\Http\Controllers\Admin\IdCards;

use App\Http\Controllers\Concerns\StreamsFilesToZip;
use App\Http\Controllers\Controller;
use App\Models\IdCardIssue;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class IdCardDownloadController extends Controller
{
    use StreamsFilesToZip;

    public function __invoke(IdCardIssue $issue): Response|StreamedResponse
    {
        $file = $issue->file;

        if (! $file) {
            abort(404);
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            abort(404);
        }

        $filename = sprintf('%s-front.png', $issue->serial);

        return $disk->download($file->path, $filename);
    }

    public function downloadBack(IdCardIssue $issue): Response|StreamedResponse
    {
        $file = $issue->backFile;

        if (! $file) {
            abort(404);
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            abort(404);
        }

        $filename = sprintf('%s-back.png', $issue->serial);

        return $disk->download($file->path, $filename);
    }

    /**
     * Serve the front image inline (Content-Disposition: inline) so it can
     * be used directly as an <img src="..."> in the admin preview modal
     * without forcing a download dialog.
     */
    public function view(IdCardIssue $issue): Response|StreamedResponse
    {
        return $this->inlineImage($issue->file);
    }

    public function viewBack(IdCardIssue $issue): Response|StreamedResponse
    {
        return $this->inlineImage($issue->backFile);
    }

    /**
     * Bulk zip of the selected GENERATED issues' front/back PNGs.
     *
     * Relocated here from IdCardIssues::bulkDownloadZip() (a Livewire action) to
     * fix a production OOM: Livewire 3's SupportFileDownloads feature reads any
     * StreamedResponse/BinaryFileResponse a component action returns FULLY into
     * memory (base64-encoded) to smuggle it through the AJAX response cycle. A
     * multi-card zip blew past the 256MB PHP memory_limit inside Livewire's own
     * internals. A plain controller action streams the file straight through
     * PHP-FPM via response()->download() instead — the same pattern already used
     * by the per-issue routes above. The Livewire component now only validates
     * the selection and redirects here (a redirect is a tiny effect payload, so
     * SupportFileDownloads never sees a file response at all).
     *
     * Accepts issue ids via `?ids[]=1&ids[]=2...` (GET, matching this controller's
     * existing routes) — this is an admin bulk action behind
     * `admin.permission:id_cards.generate`, not attacker-facing input.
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

        $issues = IdCardIssue::query()
            ->with(['file', 'backFile'])
            ->whereIn('id', $ids)
            ->where('status', IdCardIssue::STATUS_GENERATED)
            ->get();

        if ($issues->isEmpty()) {
            abort(404);
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'idcards-').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($zipPath);
            abort(500, 'Could not create archive.');
        }

        // Stream each PNG into the archive straight from disk via addFile() rather
        // than addFromString(Storage::get()). The old form read EVERY selected
        // card's front+back blob fully into PHP memory before zipping — a bulk zip
        // of a large org blew past memory_limit. addFile() lets ZipArchive read each
        // file lazily at close(), so only one card's bytes are ever in flight.
        // (Mirrors App\Services\...\TenantExportService's addFile() streaming.)
        //
        // $tempFiles holds copies made ONLY for non-local disks (S3, etc.), which
        // have no local path to hand ZipArchive. They must survive until close()
        // reads them, so they are unlinked AFTER the archive is finalized.
        //
        // The whole build runs under try/finally: the non-local temp copies are
        // ALWAYS unlinked (success or throw), and the on-disk $zipPath is unlinked
        // on any early exit — the ONLY path that keeps it is the successful
        // response()->download(...)->deleteFileAfterSend(true) below, which owns its
        // deletion. Without this, a throw mid-loop (or abort(404) on an empty set)
        // leaked both the copies and the half-written zip into sys_get_temp_dir.
        $tempFiles = [];
        $streamed = false;

        try {
            $added = 0;

            foreach ($issues as $issue) {
                foreach ([[$issue->file, '-front.png'], [$issue->backFile, '-back.png']] as [$file, $suffix]) {
                    if (! $file) {
                        continue;
                    }

                    $absolute = $this->localPathForZip($file, $tempFiles);

                    if ($absolute === null) {
                        continue;
                    }

                    $zip->addFile($absolute, $issue->serial.$suffix);
                    $added++;
                }
            }

            $zip->close();

            if ($added === 0) {
                abort(404);
            }

            $filename = 'id-cards-'.now()->format('Y-m-d-His').'.zip';

            $response = response()->download($zipPath, $filename)->deleteFileAfterSend(true);
            $streamed = true;

            return $response;
        } finally {
            // The non-local temp copies are read during $zip->close(); once we are
            // past the build (success or throw) they can go.
            foreach ($tempFiles as $tempFile) {
                @unlink($tempFile);
            }

            // On any non-success exit the zip never streams, so remove it here;
            // on success deleteFileAfterSend() owns it.
            if (! $streamed) {
                @unlink($zipPath);
            }
        }
    }

    private function inlineImage($file): Response|StreamedResponse
    {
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
}
