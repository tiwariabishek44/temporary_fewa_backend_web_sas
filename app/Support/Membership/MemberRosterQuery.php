<?php

namespace App\Support\Membership;

use App\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class MemberRosterQuery
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public static function build(array $filters = []): Builder
    {
        $query = Member::query()
            ->with([
                'user',
                'profilePhotoFile',
                'membershipType',
                'currentMembershipTerm' => fn ($term) => $term->with('invoices'),
                'latestMembershipRequest.documents',
            ])
            ->orderByRaw('CASE WHEN members.member_code IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw("COALESCE(members.member_code, '') ASC")
            ->orderByDesc('members.created_at')
            ->orderBy('members.id');

        self::applySearchFilter($query, Arr::get($filters, 'search'));
        self::applyStatusFilter($query, Arr::get($filters, 'status'));
        self::applyMembershipTypeFilter($query, Arr::get($filters, 'membership_type'));
        self::applyExpiringFilter($query, Arr::get($filters, 'expiring_in'));
        self::applyMissingDocsFilter($query, Arr::get($filters, 'missing_docs', false));
        self::applyDocumentsPendingFilter($query, Arr::get($filters, 'documents_pending', false));
        self::applySuspendedFilter($query, Arr::get($filters, 'suspended_only', false));
        self::applyAccountStatusFilter($query, Arr::get($filters, 'account_status'));

        return $query;
    }

    private static function applySearchFilter(Builder $query, ?string $search): void
    {
        $search = trim((string) $search);

        if ($search === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($search): void {
            $builder->where('members.member_code', 'like', '%'.$search.'%')
                ->orWhereHas('user', function (Builder $userQuery) use ($search): void {
                    $userQuery->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                })
                ->orWhereHas('latestMembershipRequest', function (Builder $requestQuery) use ($search): void {
                    $requestQuery->where('name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
        });
    }

    private static function applyStatusFilter(Builder $query, ?string $status): void
    {
        if ($status === null || $status === '') {
            return;
        }

        if ($status === 'pending') {
            $query->where(function (Builder $builder): void {
                $builder->whereDoesntHave('currentMembershipTerm')
                    ->orWhereHas('currentMembershipTerm', function (Builder $termQuery): void {
                        $termQuery->where('status', 'pending');
                    });
            });

            return;
        }

        $query->whereHas('currentMembershipTerm', function (Builder $termQuery) use ($status): void {
            $termQuery->where('status', $status);
        });
    }

    private static function applyMembershipTypeFilter(Builder $query, mixed $membershipTypeId): void
    {
        if ($membershipTypeId === null || $membershipTypeId === '') {
            return;
        }

        $query->where('members.membership_type_id', (int) $membershipTypeId);
    }

    private static function applyExpiringFilter(Builder $query, ?string $expiringIn): void
    {
        if (! in_array($expiringIn, ['7', '14', '30'], true)) {
            return;
        }

        $days = (int) $expiringIn;
        $now = CarbonImmutable::now();
        $end = $now->addDays($days);

        $query->whereHas('currentMembershipTerm', function (Builder $termQuery) use ($now, $end): void {
            $termQuery->where('status', 'active')
                ->whereNotNull('term_end')
                ->whereBetween('term_end', [$now->toDateString(), $end->toDateString()]);
        });
    }

    private static function applyMissingDocsFilter(Builder $query, mixed $missingDocs): void
    {
        if (! filter_var($missingDocs, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $query->where(function (Builder $builder): void {
            // Members with documents_pending flag (imported without docs)
            $builder->where('members.documents_pending', true);

            $builder->orWhereDoesntHave('latestMembershipRequest');

            $builder->orWhereHas('latestMembershipRequest', function (Builder $requestQuery): void {
                $requestQuery->whereExists(function ($subQuery): void {
                    $subQuery->select(DB::raw('1'))
                        ->from('document_types as dt')
                        ->where('dt.is_active', true)
                        ->whereRaw('JSON_CONTAINS(dt.for_membership_type_ids, CAST(membership_requests.membership_type_id AS JSON))')
                        ->whereNotExists(function ($missing) {
                            $missing->select(DB::raw('1'))
                                ->from('membership_request_documents as mrd')
                                ->whereColumn('mrd.document_type_id', 'dt.id')
                                ->whereColumn('mrd.membership_request_id', 'membership_requests.id')
                                ->where('mrd.status', 'approved');
                        });
                });
            });
        });
    }

    private static function applyDocumentsPendingFilter(Builder $query, mixed $documentsPending): void
    {
        if (! filter_var($documentsPending, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $query->where('members.documents_pending', true);
    }

    private static function applySuspendedFilter(Builder $query, mixed $suspendedOnly): void
    {
        if (! filter_var($suspendedOnly, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $query->whereHas('currentMembershipTerm', function (Builder $termQuery): void {
            $termQuery->where('status', 'suspended');
        });
    }

    private static function applyAccountStatusFilter(Builder $query, ?string $accountStatus): void
    {
        if ($accountStatus === 'active') {
            $query->where('members.is_active', true);

            return;
        }

        if ($accountStatus === 'inactive') {
            $query->where('members.is_active', false);
        }
    }
}
