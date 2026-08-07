<?php

namespace App\Livewire\Admin\Adr;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Filter UI for ADR CSV export.
 *
 * The actual download is handled by a dedicated controller route
 * (admin.adr.reports.export.download) so the browser navigates directly
 * to the streamed response without Livewire's JSON envelope interfering.
 * This page renders the filter form (GET, plain HTML) that submits to that
 * controller route.
 */
class ReportExportPage extends Component
{
    public string $statusFilter = '';
    public string $seriousnessFilter = '';
    public string $dateFrom = '';
    public string $dateTo = '';

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'adr.reports.export')) {
            abort(403);
        }
    }

    public function render(): View
    {
        return view('livewire.admin.adr.report-export-page', [
            'statuses' => config('adr.enums.report_status'),
            'seriousness' => config('adr.enums.seriousness'),
            'downloadUrl' => route('admin.adr.reports.export.download'),
        ])->layout('layouts.dashboard', ['title' => __('adr.title_export')]);
    }
}
