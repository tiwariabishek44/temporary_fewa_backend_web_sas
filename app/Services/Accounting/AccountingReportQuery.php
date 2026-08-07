<?php

namespace App\Services\Accounting;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Support\Reports\ReportDateRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aggregate queries for the accounting reports/dashboard pages.
 *
 * Mirrors FinancialReportQuery's filter-DSL: callers pass an array with
 * `from`, `to`, `range`, `type`, `category_id`, `payment_method_id`, `search`,
 * `include_voided`, `include_mirrored`, and the methods compose builders /
 * return aggregated rows.
 */
class AccountingReportQuery
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{income_total: float, expense_total: float, net: float, income_count: int, expense_count: int, mirrored_count: int}
     */
    public function metrics(array $filters = []): array
    {
        $base = $this->base($filters);

        $incomeTotal = (float) (clone $base)
            ->where('type', AccountingTransaction::TYPE_INCOME)
            ->sum('amount_npr');

        $expenseTotal = (float) (clone $base)
            ->where('type', AccountingTransaction::TYPE_EXPENSE)
            ->sum('amount_npr');

        $incomeCount = (clone $base)
            ->where('type', AccountingTransaction::TYPE_INCOME)
            ->count();

        $expenseCount = (clone $base)
            ->where('type', AccountingTransaction::TYPE_EXPENSE)
            ->count();

        $mirroredCount = (clone $base)
            ->where('source', AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT)
            ->count();

        return [
            'income_total' => $incomeTotal,
            'expense_total' => $expenseTotal,
            'net' => $incomeTotal - $expenseTotal,
            'income_count' => $incomeCount,
            'expense_count' => $expenseCount,
            'mirrored_count' => $mirroredCount,
        ];
    }

    /**
     * Aggregated totals grouped by category. Each row carries the category
     * id, name, type, color, and total amount.
     *
     * @param  array<string, mixed>  $filters
     */
    public function byCategory(array $filters = []): Collection
    {
        return $this->base($filters)
            ->select([
                'accounting_transactions.category_id',
                'accounting_transactions.type',
                DB::raw('SUM(accounting_transactions.amount_npr) as total'),
                DB::raw('COUNT(*) as count'),
            ])
            ->groupBy('accounting_transactions.category_id', 'accounting_transactions.type')
            ->with('category:id,name_en,name_ne,color,parent_id')
            ->get()
            ->map(function (AccountingTransaction $row): array {
                $category = $row->category;

                return [
                    'category_id' => $row->category_id,
                    'name_en' => $category?->name_en,
                    'name_ne' => $category?->name_ne,
                    'color' => $category?->color,
                    'parent_id' => $category?->parent_id,
                    'type' => $row->type,
                    'total' => (float) $row->total,
                    'count' => (int) $row->count,
                ];
            })
            ->sortByDesc('total')
            ->values();
    }

    /**
     * Monthly income/expense totals over the filter window.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array{month:string,income:float,expense:float,net:float}>
     */
    public function byMonth(array $filters = []): Collection
    {
        $rows = $this->base($filters)
            ->select([
                DB::raw("DATE_FORMAT(occurred_on, '%Y-%m') as month"),
                'type',
                DB::raw('SUM(amount_npr) as total'),
            ])
            ->groupBy('month', 'type')
            ->orderBy('month')
            ->get();

        $buckets = [];
        foreach ($rows as $row) {
            $month = $row->month;
            if (! isset($buckets[$month])) {
                $buckets[$month] = ['month' => $month, 'income' => 0.0, 'expense' => 0.0, 'net' => 0.0];
            }
            $key = $row->type === AccountingTransaction::TYPE_INCOME ? 'income' : 'expense';
            $buckets[$month][$key] = (float) $row->total;
        }

        foreach ($buckets as &$bucket) {
            $bucket['net'] = $bucket['income'] - $bucket['expense'];
        }

        return collect(array_values($buckets));
    }

    /**
     * Builder for the paginated transactions list page.
     *
     * @param  array<string, mixed>  $filters
     */
    public function transactions(array $filters = []): Builder
    {
        return $this->base($filters)
            ->with(['category:id,name_en,name_ne,color,type', 'paymentMethod:id,name_en,name_ne', 'recordedBy:id,name'])
            ->orderByDesc('occurred_on')
            ->orderByDesc('id');
    }

    /**
     * Build the base filtered query used by every method.
     *
     * @param  array<string, mixed>  $filters
     */
    private function base(array $filters): Builder
    {
        $filters = array_merge([
            'from' => null,
            'to' => null,
            'range' => null,
            'type' => null,
            'category_id' => null,
            'payment_method_id' => null,
            'search' => null,
            'include_voided' => false,
            'include_mirrored' => true,
        ], $filters);

        // Resolve range/from/to into a normalised date window.
        [$rangeStart, $rangeEnd] = ReportDateRange::resolve(array_filter($filters, fn ($v) => $v !== null));
        $from = $filters['from'] ?? ($rangeStart?->toDateString());
        $to = $filters['to'] ?? ($rangeEnd?->toDateString());

        $query = AccountingTransaction::query();

        if (! $filters['include_voided']) {
            $query->notVoided();
        }

        if (! $filters['include_mirrored']) {
            $query->manual();
        }

        if ($filters['type'] !== null && $filters['type'] !== '') {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['category_id'])) {
            // category_id can be a parent — expand to include its leaf children.
            $ids = is_array($filters['category_id'])
                ? $filters['category_id']
                : [(int) $filters['category_id']];

            $childIds = AccountingCategory::query()
                ->whereIn('parent_id', $ids)
                ->pluck('id')
                ->all();

            $query->whereIn('category_id', array_merge($ids, $childIds));
        }

        if (! empty($filters['payment_method_id'])) {
            $query->where('payment_method_id', $filters['payment_method_id']);
        }

        if (! empty($filters['search'])) {
            $term = '%'.trim((string) $filters['search']).'%';
            $query->where(function (Builder $scope) use ($term): void {
                $scope->where('description', 'like', $term)
                    ->orWhere('description_ne', 'like', $term)
                    ->orWhere('reference_no', 'like', $term)
                    ->orWhere('payee_or_payer', 'like', $term);
            });
        }

        if ($from !== null) {
            $query->where('occurred_on', '>=', $from);
        }

        if ($to !== null) {
            $query->where('occurred_on', '<=', $to);
        }

        return $query;
    }
}
