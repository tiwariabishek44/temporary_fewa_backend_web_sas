<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Services\Forms\FormSubmissionExport;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Task 13 — single-action controller streaming a form's submissions as CSV/XLSX.
 *
 * A plain GET controller (not a Livewire action) because Livewire actions return
 * over the JSON wire protocol and can't emit a streamed file; the browser
 * navigates straight here (mirrors Admin\Adr\ExportController).
 *
 * Authorizes form_generator.submissions.export here as defence-in-depth even
 * though the route middleware also enforces it. `?format=csv|xlsx` selects the
 * writer; default csv.
 */
class FormSubmissionExportController extends Controller
{
    public function __construct(private readonly FormSubmissionExport $export) {}

    public function __invoke(Request $request, Form $form): StreamedResponse
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'form_generator.submissions.export'),
            403,
        );

        $format = strtolower((string) $request->query('format', 'csv'));
        $base = 'form-'.($form->slug ?: $form->id).'-submissions-'.now()->format('Ymd-His');

        if ($format === 'xlsx') {
            return $this->export->xlsxResponse($form, $base.'.xlsx');
        }

        return $this->export->csvResponse($form, $base.'.csv');
    }
}
