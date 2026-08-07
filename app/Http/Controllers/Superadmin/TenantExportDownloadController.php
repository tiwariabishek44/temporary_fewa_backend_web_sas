<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\TenantExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TenantExportDownloadController extends Controller
{
    /**
     * Download a completed export. The route is wrapped in `signed` so a
     * pre-signed URL is required; we additionally re-check `expires_at`
     * on the export row itself to honour the documented retention policy.
     */
    public function __invoke(Request $request): BinaryFileResponse
    {
        // Bypass route model binding because the {centraldomain} wildcard
        // collides with positional injection and TenantExport lives on the
        // `central` connection (not the default).
        $exportId = (int) $request->route('export');
        $export = TenantExport::on('central')->findOrFail($exportId);

        abort_unless($export->isCompleted(), 410, 'Export is not ready.');
        abort_if($export->isExpired(), 410, 'Export has expired.');
        abort_if($export->storage_path === null, 410, 'Export file is missing.');

        $disk = Storage::disk($export->storage_disk);
        abort_unless($disk->exists($export->storage_path), 404, 'Export file is missing on disk.');

        $absolute = $disk->path($export->storage_path);
        $filename = "tenant-{$export->tenant_id}-export-{$export->id}.zip";

        return response()->download($absolute, $filename, [
            'Content-Type' => 'application/zip',
        ]);
    }
}
