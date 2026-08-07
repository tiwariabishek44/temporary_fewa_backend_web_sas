<?php

namespace App\Livewire\Admin\Reports;

use App\Models\Payment;
use App\Support\Permissions\PermissionHelper;
use App\Support\Reports\FinancialReportQuery;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class FinancialReport extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public ?string $status = null;

    public ?string $method = null;

    public ?string $source = null;

    public string $rangePreset = 'all';

    public ?string $year = null;

    public ?string $month = null;

    public ?string $from = null;

    public ?string $to = null;

    protected int $perPage = 20;

    public bool $canExport = false;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'reports.financial.view'), 403);

        $this->canExport = PermissionHelper::adminCan($admin, 'reports.financial.export');
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'method', 'source', 'rangePreset', 'year', 'month', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function updatedRangePreset(): void
    {
        if ($this->rangePreset !== 'custom') {
            $this->from = null;
            $this->to = null;
        }
    }

    public function updatedYear($value): void
    {
        if ($value === '' || $value === null) {
            $this->year = null;
        }
    }

    public function updatedMonth($value): void
    {
        if ($value === '' || $value === null) {
            $this->month = null;
        }
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'status',
            'method',
            'source',
            'rangePreset',
            'year',
            'month',
            'from',
            'to',
        ]);

        $this->rangePreset = 'all';
        $this->resetPage();
    }

    /**
     * OOM FIX — redirect to a streaming GET controller instead of returning the
     * file from this Livewire action (Livewire 3 base64-buffers a returned file
     * response into the AJAX payload). The `reports.financial.export` guard is
     * kept here for parity; the target route re-enforces the same permission.
     * Return type MUST be `mixed`: redirect() is rebound to Livewire's Redirector.
     */
    public function exportCsv(): mixed
    {
        abort_unless($this->canExport, 403);

        return redirect()->route('admin.reports.financial.export.csv', $this->filters());
    }

    public function exportXlsx(): mixed
    {
        abort_unless($this->canExport, 403);

        return redirect()->route('admin.reports.financial.export.xlsx', $this->filters());
    }

    public function render(): View
    {
        $filters = $this->filters();
        $metrics = FinancialReportQuery::metrics($filters);

        $transactions = FinancialReportQuery::transactions($filters)
            ->paginate($this->perPage);

        $statusOptions = [
            null => __('reports.financial.filters.status_all'),
            Payment::STATUS_PENDING_REVIEW => __('reports.financial.status.pending_review'),
            Payment::STATUS_SUCCEEDED => __('reports.financial.status.succeeded'),
            Payment::STATUS_FAILED => __('reports.financial.status.failed'),
            Payment::STATUS_REVERSED => __('reports.financial.status.reversed'),
        ];

        return view('livewire.admin.reports.financial-report', [
            'metrics' => $metrics,
            'transactions' => $transactions,
            'statusOptions' => $statusOptions,
            'methodOptions' => $this->methodOptions(),
            'sourceOptions' => $this->sourceOptions(),
            'rangeOptions' => $this->rangeOptions(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        return [
            'search' => $this->search,
            'status' => $this->status,
            'method' => $this->method,
            'source' => $this->source,
            'range' => $this->rangePreset,
            'year' => $this->year,
            'month' => $this->month,
            'from' => $this->from,
            'to' => $this->to,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function methodOptions(): array
    {
        $methods = Payment::query()
            ->select('method')
            ->whereNotNull('method')
            ->distinct()
            ->orderBy('method')
            ->pluck('method')
            ->filter()
            ->all();

        $options = [null => __('reports.financial.filters.method_all')];

        foreach ($methods as $method) {
            $options[$method] = ucfirst(str_replace('_', ' ', (string) $method));
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function sourceOptions(): array
    {
        $sources = Payment::query()
            ->select('source')
            ->whereNotNull('source')
            ->distinct()
            ->orderBy('source')
            ->pluck('source')
            ->filter()
            ->all();

        $options = [null => __('reports.financial.filters.source_all')];

        foreach ($sources as $source) {
            $options[$source] = ucfirst(str_replace('_', ' ', (string) $source));
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function rangeOptions(): array
    {
        return [
            'all' => __('reports.financial.filters.range_all'),
            'this_month' => __('reports.financial.filters.range_this_month'),
            'this_year' => __('reports.financial.filters.range_this_year'),
            'last_30_days' => __('reports.financial.filters.range_last_30_days'),
            'last_90_days' => __('reports.financial.filters.range_last_90_days'),
            'custom' => __('reports.financial.filters.range_custom'),
        ];
    }
}
