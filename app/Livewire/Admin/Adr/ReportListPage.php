<?php

namespace App\Livewire\Admin\Adr;

use App\Models\AdrReport;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class ReportListPage extends Component
{
    use WithPagination;

    public string $statusFilter = '';
    public string $seriousnessFilter = '';
    public string $search = '';

    /** @var array<string, string> */
    protected $queryString = ['statusFilter', 'seriousnessFilter', 'search'];

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'adr.reports.view')) {
            abort(403);
        }
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSeriousnessFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = AdrReport::query()
            ->with('member')
            ->orderByDesc('submitted_at');

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->seriousnessFilter !== '') {
            $query->where('seriousness', $this->seriousnessFilter);
        }

        if ($this->search !== '') {
            $search = $this->search;
            $query->where(function ($q) use ($search) {
                $q->where('drug_name', 'like', '%'.$search.'%')
                    ->orWhere('tracking_id', 'like', '%'.$search.'%')
                    ->orWhere('patient_initials', 'like', '%'.$search.'%');
            });
        }

        return view('livewire.admin.adr.report-list-page', [
            'reports' => $query->paginate(25),
            'statuses' => config('adr.enums.report_status'),
            'seriousness' => config('adr.enums.seriousness'),
        ])->layout('layouts.dashboard', ['title' => __('adr.title')]);
    }
}
