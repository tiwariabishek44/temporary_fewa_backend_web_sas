<?php

namespace App\Http\Controllers\Admin\Adr;

use App\Http\Controllers\Controller;
use App\Models\AdrReport;
use App\Services\Adr\AdrExportService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Single-action controller for streaming the ADR CSV download.
 *
 * Separated from the Livewire export page because Livewire actions cannot
 * return a streamed file response directly — they go through the JSON wire
 * protocol. A plain GET controller route lets the browser navigate directly
 * to the streamed CSV.
 *
 * Permission: adr.reports.export (also enforced by route middleware, but
 * checked here as defence-in-depth).
 */
class ExportController extends Controller
{
    public function __invoke(Request $request, AdrExportService $service): StreamedResponse
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'adr.reports.export'),
            403
        );

        $query = AdrReport::query();

        if ($request->filled('statusFilter')) {
            $query->where('status', $request->input('statusFilter'));
        }

        if ($request->filled('seriousnessFilter')) {
            $query->where('seriousness', $request->input('seriousnessFilter'));
        }

        if ($request->filled('dateFrom')) {
            $query->whereDate('submitted_at', '>=', $request->input('dateFrom'));
        }

        if ($request->filled('dateTo')) {
            $query->whereDate('submitted_at', '<=', $request->input('dateTo'));
        }

        $filename = 'adr-reports-'.now()->format('Y-m-d-His').'.csv';

        return $service->csvStream($query, $filename);
    }
}
