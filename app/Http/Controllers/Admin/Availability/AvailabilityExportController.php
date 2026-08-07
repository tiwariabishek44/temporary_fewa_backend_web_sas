<?php

namespace App\Http\Controllers\Admin\Availability;

use App\Http\Controllers\Controller;
use App\Models\AvailabilityNetwork;
use App\Services\Availability\AvailabilityExport;
use App\Support\Permissions\PermissionHelper;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 5 Task 2 — single-action controller streaming a network's approved
 * providers as CSV for the admin reports page.
 *
 * A plain GET controller (not a Livewire action) because Livewire actions
 * return over the JSON wire protocol and can't emit a streamed file; the
 * browser navigates straight here (mirrors Admin\FormSubmissionExportController
 * and Admin\Adr\ExportController).
 *
 * Authorizes availability.view here as defence-in-depth even though the
 * route middleware (admin.permission:availability.view) also enforces it.
 */
class AvailabilityExportController extends Controller
{
    public function __construct(private readonly AvailabilityExport $export) {}

    public function __invoke(AvailabilityNetwork $network): StreamedResponse
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'availability.view'),
            403,
        );

        $base = 'availability-'.($network->slug ?: $network->id).'-providers-'.now()->format('Ymd-His').'.csv';

        return $this->export->csvResponse($network, $base);
    }
}
