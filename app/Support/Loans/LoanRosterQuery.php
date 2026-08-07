<?php

namespace App\Support\Loans;

use App\Models\Loan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class LoanRosterQuery
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public static function build(array $filters = []): Builder
    {
        $query = Loan::query()
            ->with([
                'member.user',
                'member.latestMembershipRequest',
                'installments' => fn ($q) => $q
                    ->whereNotIn('status', ['paid'])
                    ->orderBy('due_date')
                    ->limit(1),
            ])
            ->withCount(['installments'])
            ->orderByDesc('created_at');

        self::applySearchFilter($query, Arr::get($filters, 'search'));
        self::applyStatusFilter($query, Arr::get($filters, 'status'));
        self::applyDateRangeFilter($query, Arr::get($filters, 'from'), Arr::get($filters, 'to'));

        return $query;
    }

    private static function applySearchFilter(Builder $query, ?string $search): void
    {
        if (! $search || trim($search) === '') {
            return;
        }

        $query->where(function (Builder $q) use ($search): void {
            $q->where('loan_number', 'like', '%'.$search.'%')
                ->orWhereHas('member.user', function (Builder $uq) use ($search): void {
                    $uq->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
        });
    }

    private static function applyStatusFilter(Builder $query, ?string $status): void
    {
        if (! $status) {
            return;
        }

        $query->where('status', $status);
    }

    private static function applyDateRangeFilter(Builder $query, ?string $from, ?string $to): void
    {
        if ($from) {
            $query->where('disbursement_date', '>=', $from);
        }

        if ($to) {
            $query->where('disbursement_date', '<=', $to);
        }
    }
}
