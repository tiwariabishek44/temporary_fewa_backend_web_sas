<?php

namespace App\Livewire\Admin\Accounting;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Services\Accounting\AccountingReportQuery;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Period-summary report with by-category breakdown and (in FY mode)
 * month-by-month grid. CSV / XLSX export reuses the current filters.
 */
class ReportPage extends Component
{
    use InteractsWithToasts;

    public string $rangePreset = 'this_month';

    public ?string $from = null;

    public ?string $to = null;

    public bool $canExport = false;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.view_reports'), 403);

        $this->canExport = PermissionHelper::adminCan($admin, 'accounting.export');
    }

    public function updatedRangePreset(): void
    {
        if ($this->rangePreset !== 'custom') {
            $this->from = null;
            $this->to = null;
        }
    }

    /**
     * OOM FIX — redirect to a streaming GET controller instead of returning the
     * file from this Livewire action (Livewire 3 base64-buffers a returned file
     * response into the AJAX payload). The `accounting.export` guard is kept here
     * for parity; the target route re-enforces the same permission + module gate.
     * Return type MUST be `mixed`: redirect() is rebound to Livewire's Redirector.
     */
    public function exportCsv(): mixed
    {
        abort_unless($this->canExport, 403);

        return redirect()->route('admin.accounting.export.report.csv', [
            'range' => $this->rangePreset,
            'from' => $this->from,
            'to' => $this->to,
        ]);
    }

    public function exportXlsx(): mixed
    {
        abort_unless($this->canExport, 403);

        return redirect()->route('admin.accounting.export.report.xlsx', [
            'range' => $this->rangePreset,
            'from' => $this->from,
            'to' => $this->to,
        ]);
    }

    public function render(): View
    {
        $filters = $this->filters();
        $query = app(AccountingReportQuery::class);

        $metrics = $query->metrics($filters);
        $byCategory = $query->byCategory($filters);
        $byMonth = $this->rangePreset === 'fiscal_year' || $this->rangePreset === 'this_year'
            ? $query->byMonth($filters)
            : collect();

        $incomeTotal = (float) ($metrics['income_total'] ?? 0);
        $expenseTotal = (float) ($metrics['expense_total'] ?? 0);

        $incomeRows = $this->groupForDisplay(
            $byCategory->where('type', AccountingTransaction::TYPE_INCOME)->values(),
            $incomeTotal,
        );
        $expenseRows = $this->groupForDisplay(
            $byCategory->where('type', AccountingTransaction::TYPE_EXPENSE)->values(),
            $expenseTotal,
        );

        return view('livewire.admin.accounting.report-page', [
            'metrics' => $metrics,
            'incomeRows' => $incomeRows,
            'expenseRows' => $expenseRows,
            'byMonth' => $byMonth,
        ])->layout('layouts.dashboard', ['title' => __('accounting.reports.title')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        $range = $this->rangePreset;
        if ($range === 'fiscal_year') {
            // Use this_year as a stand-in date window; real FY math
            // requires fiscal_year_start_month from settings.
            $range = 'this_year';
        }

        return [
            'range' => $range,
            'from' => $this->from,
            'to' => $this->to,
        ];
    }

    /**
     * Group leaf rows under their parent (1-level) for the report table.
     *
     * @return array<int, array<string, mixed>>
     */
    private function groupForDisplay(\Illuminate\Support\Collection $rows, float $total): array
    {
        $byId = $rows->keyBy('category_id');
        $parents = AccountingCategory::query()
            ->whereIn('id', $rows->pluck('category_id')->all())
            ->get()
            ->keyBy('id');

        $groups = [];

        foreach ($rows as $row) {
            $cat = $parents[$row['category_id']] ?? null;
            $parentId = $cat?->parent_id ?? null;

            if ($parentId === null) {
                $groups[$row['category_id']] = [
                    'name_en' => $row['name_en'] ?? '—',
                    'total' => (float) $row['total'],
                    'count' => (int) $row['count'],
                    'share' => $total > 0 ? round(((float) $row['total'] / $total) * 100, 1) : 0,
                    'children' => [],
                ];
            }
        }

        foreach ($rows as $row) {
            $cat = $parents[$row['category_id']] ?? null;
            $parentId = $cat?->parent_id ?? null;

            if ($parentId !== null) {
                if (! isset($groups[$parentId])) {
                    // Synthesise an empty parent if missing
                    $parentName = AccountingCategory::query()->find($parentId)?->name_en ?? '—';
                    $groups[$parentId] = [
                        'name_en' => $parentName,
                        'total' => 0.0,
                        'count' => 0,
                        'share' => 0,
                        'children' => [],
                    ];
                }

                $groups[$parentId]['children'][] = [
                    'name_en' => $row['name_en'] ?? '—',
                    'total' => (float) $row['total'],
                    'count' => (int) $row['count'],
                    'share' => $total > 0 ? round(((float) $row['total'] / $total) * 100, 1) : 0,
                ];

                $groups[$parentId]['total'] += (float) $row['total'];
                $groups[$parentId]['count'] += (int) $row['count'];
                $groups[$parentId]['share'] = $total > 0 ? round($groups[$parentId]['total'] / $total * 100, 1) : 0;
            }
        }

        $list = array_values($groups);
        usort($list, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $list;
    }
}
