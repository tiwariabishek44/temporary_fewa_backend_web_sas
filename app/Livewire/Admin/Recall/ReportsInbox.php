<?php

namespace App\Livewire\Admin\Recall;

use App\Models\RecallReport;
use App\Support\Permissions\PermissionHelper;
use Livewire\Component;
use Livewire\WithPagination;

class ReportsInbox extends Component
{
    use WithPagination;

    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'recall.reports.view'),
            403
        );
    }

    public function convert(int $reportId)
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'recall.reports.view'),
            403
        );
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'recall.notices.manage'),
            403
        );

        $report = RecallReport::findOrFail($reportId);

        return redirect()->route('admin.recalls.create', [
            'prefill_report_id' => $report->id,
            'medicine_name'     => $report->product_name,
            'batch_number'      => $report->batch_number,
            'manufacturer_name' => $report->vendor,
        ]);
    }

    public function render()
    {
        $reports = RecallReport::query()
            ->whereNull('recall_notice_id')
            ->whereNull('recall_item_id')
            ->latest('submitted_at')
            ->paginate(25);

        return view('livewire.admin.recall.reports-inbox', compact('reports'))
            ->layout('layouts.dashboard', ['title' => __('recall.title_reports_inbox')]);
    }
}
