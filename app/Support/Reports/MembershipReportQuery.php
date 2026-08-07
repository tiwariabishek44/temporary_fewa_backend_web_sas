<?php

namespace App\Support\Reports;

use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Payment;
use App\Support\Membership\MemberRosterQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class MembershipReportQuery
{
    /**
     * @return array<string, int>
     */
    public static function metrics(): array
    {
        $now = CarbonImmutable::now();

        $totalMembers = Member::query()->count();

        $activeMembers = Member::query()
            ->whereHas('currentMembershipTerm', fn (Builder $term) => $term->where('status', 'active'))
            ->count();

        $expiringSoon = Membership::query()
            ->where('status', 'active')
            ->whereNotNull('term_end')
            ->whereBetween('term_end', [$now->startOfDay(), $now->addDays(30)->endOfDay()])
            ->count();

        $renewalsThisYear = Membership::query()
            ->whereNotNull('renewed_from_membership_id')
            ->whereYear('term_start', $now->year)
            ->count();

        $invoicesIssuedThisYear = Invoice::query()
            ->whereYear('issued_at', $now->year)
            ->count();

        return [
            'total_members' => $totalMembers,
            'active_members' => $activeMembers,
            'expiring_soon' => $expiringSoon,
            'renewals_this_year' => $renewalsThisYear,
            'invoices_issued_this_year' => $invoicesIssuedThisYear,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public static function members(array $filters = []): Builder
    {
        $filters = array_merge([
            'search' => null,
            'status' => null,
            'membership_type' => null,
            'renewal_bucket' => null,
            'invoice_bucket' => null,
            'has_payments' => null,
        ], $filters);

        [$rangeStart, $rangeEnd] = ReportDateRange::resolve($filters);

        $query = MemberRosterQuery::build([
            'search' => $filters['search'],
            'status' => $filters['status'],
            'membership_type' => $filters['membership_type'],
        ])
            ->withCount([
                'memberships as renewals_count' => fn (Builder $builder) => $builder->whereNotNull('renewed_from_membership_id'),
                'invoices as invoices_count',
                'payments as payments_succeeded_count' => fn (Builder $builder) => $builder->where('payments.status', Payment::STATUS_SUCCEEDED),
            ])
            ->withSum([
                'payments as payments_succeeded_sum' => fn (Builder $builder) => $builder->where('payments.status', Payment::STATUS_SUCCEEDED),
            ], 'amount_npr')
            ->select([
                'members.*',
            ])
            ->selectSub(
                Invoice::query()
                    ->selectRaw('MAX(invoices.paid_at)')
                    ->whereColumn('invoices.member_id', 'members.id'),
                'last_paid_at'
            );

        if ($rangeStart || $rangeEnd) {
            $query->whereHas('memberships', function (Builder $builder) use ($rangeStart, $rangeEnd): void {
                if ($rangeStart && $rangeEnd) {
                    $builder->whereBetween('memberships.term_start', [$rangeStart, $rangeEnd]);
                } elseif ($rangeStart) {
                    $builder->where('memberships.term_start', '>=', $rangeStart);
                } elseif ($rangeEnd) {
                    $builder->where('memberships.term_start', '<=', $rangeEnd);
                }
            });
        }

        if ($filters['renewal_bucket']) {
            $bucket = $filters['renewal_bucket'];
            if ($bucket === 'zero') {
                $query->having('renewals_count', '=', 0);
            } elseif ($bucket === 'one_plus') {
                $query->having('renewals_count', '>=', 1);
            } elseif ($bucket === 'two_plus') {
                $query->having('renewals_count', '>=', 2);
            }
        }

        if ($filters['invoice_bucket']) {
            $bucket = $filters['invoice_bucket'];
            if ($bucket === 'none') {
                $query->having('invoices_count', '=', 0);
            } elseif ($bucket === 'one_plus') {
                $query->having('invoices_count', '>=', 1);
            }
        }

        if ($filters['has_payments'] === 'yes') {
            $query->having('payments_succeeded_count', '>=', 1);
        } elseif ($filters['has_payments'] === 'no') {
            $query->having('payments_succeeded_count', '=', 0);
        }

        return $query->reorder()->orderByDesc('members.created_at');
    }
}
