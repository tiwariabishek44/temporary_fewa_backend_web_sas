<?php

namespace App\Livewire\Admin\Adr;

use App\Models\AdrReport;
use App\Services\Adr\AdrFeedbackService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ReportDetailPage extends Component
{
    public string $trackingId;
    public string $newFeedback = '';

    // Medicine catalog typeahead picker
    public ?int $medicine_id = null;
    public string $medicineQuery = '';
    public array $medicineSuggestions = [];

    public function mount(string $trackingId): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'adr.reports.view')) {
            abort(403);
        }
        $this->trackingId = $trackingId;
    }

    public function searchMedicines(\App\Services\Medicines\MedicineSearchService $svc): void
    {
        $this->medicineSuggestions = $svc->search($this->medicineQuery)
            ->map(fn ($m) => [
                'id'       => $m->id,
                'name'     => $m->name,
                'strength' => $m->strength,
                'company'  => $m->company?->name,
            ])->all();
    }

    public function selectMedicine(int $id, string $displayName): void
    {
        $this->medicine_id = $id;
        $this->medicineSuggestions = [];
        $this->medicineQuery = $displayName;
    }

    public function linkMedicine(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'adr.reports.transition')) {
            abort(403);
        }

        $report = $this->loadReport();
        $report->update(['medicine_id' => $id]);
        $this->medicine_id = $id;
        $this->medicineSuggestions = [];

        session()->flash('medicine_linked', 'Medicine catalog entry linked.');
    }

    public function sendFeedback(AdrFeedbackService $service): mixed
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'adr.reports.feedback')) {
            abort(403);
        }

        $this->validate([
            'newFeedback' => ['required', 'string', 'min:1', 'max:5000'],
        ]);

        /** @var \App\Models\AdminUser $admin */
        $admin = auth('admin')->user();
        $report = $this->loadReport();
        $service->send($report, $admin, $this->newFeedback);

        $this->newFeedback = '';
        session()->flash('feedback_sent', 'Feedback sent successfully.');

        return $this->redirectRoute('admin.adr.reports.index', navigate: true);
    }

    public function markReviewed(AdrFeedbackService $service): mixed
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'adr.reports.transition')) {
            abort(403);
        }

        $report = $this->loadReport();

        if ($report->status !== 'under_review') {
            $this->addError('status', 'Report must be Under Review before it can be marked Reviewed.');

            return null;
        }

        $service->markReviewed($report);
        session()->flash('status_changed', 'Report marked as reviewed.');

        return $this->redirectRoute('admin.adr.reports.index', navigate: true);
    }

    private function loadReport(): AdrReport
    {
        return AdrReport::with(['member', 'attachments', 'feedback.adminUser'])
            ->where('tracking_id', $this->trackingId)
            ->firstOrFail();
    }

    public function render(): View
    {
        return view('livewire.admin.adr.report-detail-page', [
            'report' => $this->loadReport(),
        ])->layout('layouts.dashboard', ['title' => __('adr.title_detail')]);
    }
}
