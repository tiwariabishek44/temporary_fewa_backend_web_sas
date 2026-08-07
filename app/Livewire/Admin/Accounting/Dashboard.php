<?php

namespace App\Livewire\Admin\Accounting;

use App\Models\AccountingTransaction;
use App\Services\Accounting\AccountingReportQuery;
use App\Support\Permissions\PermissionHelper;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Treasurer's home page: 4 KPI cards, 12-month line chart, current-month
 * donut, recent 5 transactions, two CTAs.
 */
class Dashboard extends Component
{
    public bool $canCreate = false;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.view'), 403);

        $this->canCreate = PermissionHelper::adminCan($admin, 'accounting.create');
    }

    public function render(): View
    {
        $query = app(AccountingReportQuery::class);
        $today = CarbonImmutable::today();

        $thisMonth = $query->metrics(['range' => 'this_month']);
        $thisYear = $query->metrics(['range' => 'this_year']);

        $prevMonthStart = $today->startOfMonth()->subMonth();
        $prevMonth = $query->metrics([
            'range' => 'custom',
            'from' => $prevMonthStart->toDateString(),
            'to' => $prevMonthStart->endOfMonth()->toDateString(),
        ]);

        $kpis = [
            'this_month_income' => [
                'value' => (float) ($thisMonth['income_total'] ?? 0),
                'delta' => $this->percentDelta($thisMonth['income_total'] ?? 0, $prevMonth['income_total'] ?? 0),
            ],
            'this_month_expense' => [
                'value' => (float) ($thisMonth['expense_total'] ?? 0),
                'delta' => $this->percentDelta($thisMonth['expense_total'] ?? 0, $prevMonth['expense_total'] ?? 0),
            ],
            'this_month_net' => [
                'value' => (float) ($thisMonth['net'] ?? 0),
                'delta' => $this->percentDelta($thisMonth['net'] ?? 0, $prevMonth['net'] ?? 0),
            ],
            'fy_income' => [
                'value' => (float) ($thisYear['income_total'] ?? 0),
                'count' => (int) ($thisYear['income_count'] ?? 0),
            ],
        ];

        // 12-month line chart (rolling)
        $monthRange = 12;
        $start = $today->subMonths($monthRange - 1)->startOfMonth();
        $monthly = $query->byMonth([
            'range' => 'custom',
            'from' => $start->toDateString(),
            'to' => $today->endOfDay()->toDateString(),
            'include_voided' => false,
        ])->keyBy('month');

        $lineCategories = [];
        $lineIncome = [];
        $lineExpense = [];
        for ($i = 0; $i < $monthRange; $i++) {
            $m = $start->addMonths($i);
            $key = $m->format('Y-m');
            $lineCategories[] = $m->format('M');
            $lineIncome[] = (float) ($monthly[$key]['income'] ?? 0);
            $lineExpense[] = (float) ($monthly[$key]['expense'] ?? 0);
        }
        $lineData = [
            'categories' => $lineCategories,
            'income' => $lineIncome,
            'expense' => $lineExpense,
        ];

        // Donut — current month income breakdown
        $byCategory = $query->byCategory([
            'range' => 'this_month',
            'type' => AccountingTransaction::TYPE_INCOME,
        ]);

        $donutData = [
            'labels' => $byCategory->pluck('name_en')->map(fn ($n) => $n ?? '—')->all(),
            'series' => $byCategory->pluck('total')->map(fn ($v) => (float) $v)->all(),
            'colors' => $byCategory->pluck('color')->map(fn ($c) => $c ?: '#94A3B8')->all(),
        ];

        $recent = AccountingTransaction::query()
            ->with(['category:id,name_en,name_ne'])
            ->notVoided()
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $hasAnyData = AccountingTransaction::query()->exists();

        return view('livewire.admin.accounting.dashboard', [
            'kpis' => $kpis,
            'lineData' => $lineData,
            'donutData' => $donutData,
            'recent' => $recent,
            'hasAnyData' => $hasAnyData,
        ])->layout('layouts.dashboard', ['title' => __('accounting.dashboard.title')]);
    }

    private function percentDelta(float|string $current, float|string $previous): ?float
    {
        $current = (float) $current;
        $previous = (float) $previous;
        if ($previous == 0.0) {
            return null;
        }

        return round((($current - $previous) / abs($previous)) * 100, 1);
    }
}
