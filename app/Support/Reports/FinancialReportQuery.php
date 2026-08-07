<?php

namespace App\Support\Reports;

use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

class FinancialReportQuery
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function metrics(array $filters = []): array
    {
        $effective = self::effectiveTimestampExpression();

        $allTimeTotal = (float) self::baseSucceeded()->sum('amount_npr');

        $now = CarbonImmutable::now();

        $yearTotal = (float) self::baseSucceeded()
            ->whereYear($effective, $now->year)
            ->sum('amount_npr');

        $monthTotal = (float) self::baseSucceeded()
            ->whereYear($effective, $now->year)
            ->whereMonth($effective, $now->month)
            ->sum('amount_npr');

        $pendingTotal = (float) Payment::query()
            ->where('status', Payment::STATUS_PENDING_REVIEW)
            ->sum('amount_npr');

        $filters = array_merge(['range' => null], $filters);
        [$rangeStart, $rangeEnd] = ReportDateRange::resolve($filters);

        $filteredTotal = null;
        if ($rangeStart || $rangeEnd) {
            $filteredTotal = (float) self::baseSucceeded()
                ->tap(fn (Builder $query) => self::applyDateWindow($query, $rangeStart, $rangeEnd))
                ->sum('amount_npr');
        }

        $issuedInvoices = Invoice::query()
            ->when($rangeStart || $rangeEnd, fn (Builder $query) => self::applyDateWindow($query, $rangeStart, $rangeEnd, 'invoices.paid_at'))
            ->where('status', Invoice::STATUS_PAID)
            ->count();

        return [
            'total_all_time' => $allTimeTotal,
            'total_this_year' => $yearTotal,
            'total_this_month' => $monthTotal,
            'total_pending' => $pendingTotal,
            'total_in_filter' => $filteredTotal,
            'paid_invoice_count_in_filter' => $issuedInvoices,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public static function transactions(array $filters = []): Builder
    {
        $filters = array_merge([
            'status' => null,
            'method' => null,
            'source' => null,
            'search' => null,
        ], $filters);

        [$start, $end] = ReportDateRange::resolve($filters);
        $effective = self::effectiveTimestampExpression();

        $query = Payment::query()
            ->with([
                'invoice.member.user',
                'invoice.membershipRequest',
                'paymentMethod',
            ])
            ->when($filters['status'], function (Builder $builder) use ($filters): void {
                $builder->where('payments.status', $filters['status']);
            })
            ->when($filters['method'], function (Builder $builder) use ($filters): void {
                $builder->where('payments.method', $filters['method']);
            })
            ->when($filters['source'], function (Builder $builder) use ($filters): void {
                $builder->where('payments.source', $filters['source']);
            })
            ->when($filters['search'], function (Builder $builder) use ($filters): void {
                $search = trim((string) $filters['search']);
                if ($search === '') {
                    return;
                }

                $builder->where(function (Builder $scope) use ($search): void {
                    $scope->where('payments.txn_ref', 'like', '%'.$search.'%')
                        ->orWhereHas('invoice', function (Builder $invoiceQuery) use ($search): void {
                            $invoiceQuery->where('reference_no', 'like', '%'.$search.'%')
                                ->orWhereHas('membershipRequest', function (Builder $requestQuery) use ($search): void {
                                    $requestQuery->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                })
                                ->orWhereHas('member.user', function (Builder $userQuery) use ($search): void {
                                    $userQuery->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->tap(function (Builder $builder) use ($start, $end): void {
                self::applyDateWindow($builder, $start, $end);
            })
            ->orderByDesc($effective)
            ->orderByDesc('payments.id');

        return $query;
    }

    private static function baseSucceeded(): Builder
    {
        return Payment::query()->where('status', Payment::STATUS_SUCCEEDED);
    }

    private static function effectiveTimestampExpression(): Expression
    {
        return DB::raw('COALESCE(payments.reviewed_at, payments.submitted_at, payments.created_at)');
    }

    private static function applyDateWindow(Builder $query, ?CarbonImmutable $start, ?CarbonImmutable $end, Expression|string|null $column = null): void
    {
        $column ??= self::effectiveTimestampExpression();

        if ($start && $end) {
            $query->whereBetween($column, [$start, $end]);

            return;
        }

        if ($start) {
            $query->where($column, '>=', $start);
        }

        if ($end) {
            $query->where($column, '<=', $end);
        }
    }
}
