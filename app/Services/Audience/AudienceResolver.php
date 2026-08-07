<?php

namespace App\Services\Audience;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for resolving an audience (a set of member User IDs)
 * from the notification/poll audience filter vocabulary.
 *
 * The where-clause logic here was extracted verbatim from
 * NotificationDispatcher::determineRecipientIds() so that notifications and
 * polls share one definition of "who is in this audience". The dispatcher's
 * payload-specific concerns (direct user_id short-circuit and target_user_ids
 * merge) remain in the dispatcher; this resolver operates purely on the
 * audience_filters JSON.
 *
 * Supported filter keys:
 *   broadcast, include_admins, membership_status, membership_type_ids,
 *   user_ids, account_source, preferred_locales, member_is_active,
 *   member_is_lifetime, expiring_within_days, missing_documents.
 */
class AudienceResolver
{
    /**
     * @param  array<string,mixed>  $filters
     * @return Collection<int,int>
     */
    public function resolveUserIds(array $filters): Collection
    {
        return $this->baseQuery($filters)->pluck('id')->map(static fn ($id) => (int) $id);
    }

    /**
     * @param  array<string,mixed>  $filters
     */
    public function count(array $filters): int
    {
        return $this->baseQuery($filters)->count();
    }

    /**
     * Efficient single-user membership check.
     *
     * @param  array<string,mixed>  $filters
     */
    public function includes(array $filters, int $userId): bool
    {
        return $this->baseQuery($filters)->whereKey($userId)->exists();
    }

    /**
     * Build the User query for the given audience filters.
     *
     * This mirrors NotificationDispatcher::determineRecipientIds() exactly for
     * the filter-driven portion (everything except the dispatcher's direct
     * user_id short-circuit and target_user_ids merge).
     *
     * @param  array<string,mixed>  $filters
     */
    private function baseQuery(array $filters): Builder
    {
        $audienceFilters = $filters;

        $broadcast = (bool) ($audienceFilters['broadcast'] ?? false);
        $includeAdmins = (bool) Arr::pull($audienceFilters, 'include_admins', false);
        Arr::forget($audienceFilters, ['environment']);
        $audienceFilters = Arr::except($audienceFilters, ['broadcast']);

        $query = User::query()
            ->select('id')
            ->where('is_active', true);

        if (! $includeAdmins) {
            $query->where('is_admin', false);
        }

        if (! empty($audienceFilters['membership_status'])) {
            $statuses = (array) $audienceFilters['membership_status'];
            $query->whereHas('member.memberships', static function ($builder) use ($statuses): void {
                $builder->whereIn('status', $statuses);
            });
        }

        if (! empty($audienceFilters['membership_type_ids'])) {
            $typeIds = (array) $audienceFilters['membership_type_ids'];
            $query->whereHas('member', static function ($builder) use ($typeIds): void {
                $builder->whereIn('membership_type_id', $typeIds);
            });
        }

        if (! empty($audienceFilters['user_ids'])) {
            $query->whereIn('id', (array) $audienceFilters['user_ids']);
        }

        if (! empty($audienceFilters['account_source'])) {
            $accountSources = array_filter((array) $audienceFilters['account_source']);
            $query->whereHas('member', static function ($builder) use ($accountSources): void {
                $builder->whereIn('account_source', $accountSources);
            });
        }

        if (! empty($audienceFilters['preferred_locales'])) {
            $locales = array_filter((array) $audienceFilters['preferred_locales']);
            $query->whereIn('preferred_locale', $locales);
        }

        if (array_key_exists('member_is_active', $audienceFilters)) {
            $memberIsActive = (bool) $audienceFilters['member_is_active'];
            $query->whereHas('member', static function ($builder) use ($memberIsActive): void {
                $builder->where('is_active', $memberIsActive);
            });
        }

        if (array_key_exists('member_is_lifetime', $audienceFilters)) {
            $memberIsLifetime = (bool) $audienceFilters['member_is_lifetime'];
            $query->whereHas('member', static function ($builder) use ($memberIsLifetime): void {
                $builder->where('is_lifetime', $memberIsLifetime);
            });
        }

        if (! empty($audienceFilters['expiring_within_days'])) {
            $days = (int) $audienceFilters['expiring_within_days'];
            if ($days > 0) {
                $now = now()->startOfDay();
                $end = $now->copy()->addDays($days);

                $query->whereHas('member.currentMembershipTerm', static function ($termQuery) use ($now, $end): void {
                    $termQuery->where('status', 'active')
                        ->whereNotNull('term_end')
                        ->whereBetween('term_end', [$now->toDateString(), $end->toDateString()]);
                });
            }
        }

        if (! empty($audienceFilters['missing_documents'])) {
            $query->whereHas('member', static function ($memberQuery): void {
                $memberQuery->where(function ($builder): void {
                    $builder->whereDoesntHave('latestMembershipRequest');

                    $builder->orWhereHas('latestMembershipRequest', static function ($requestQuery): void {
                        $requestQuery->whereExists(function ($subQuery): void {
                            $subQuery->select(DB::raw('1'))
                                ->from('membership_type_document_requirements as mtdr')
                                ->whereColumn('mtdr.membership_type_id', 'membership_requests.membership_type_id')
                                ->whereNotExists(function ($missing): void {
                                    $missing->select(DB::raw('1'))
                                        ->from('membership_request_documents as mrd')
                                        ->whereColumn('mrd.document_type_id', 'mtdr.document_type_id')
                                        ->whereColumn('mrd.membership_request_id', 'membership_requests.id')
                                        ->where('mrd.status', 'approved');
                                });
                        });
                    });
                });
            });
        }

        if ($broadcast) {
            // Broadcasts (e.g. published notices / press releases / open polls)
            // go only to active members. `is_member` is the authoritative flag
            // the mobile app reads — gating on it excludes brand-new registrants
            // and lapsed/deprovisioned users, who keep their `member` row but
            // have `is_member` flipped to false. A bare `whereHas('member')`
            // leaked those non-members into every broadcast.
            $query->where('is_member', true);
        }

        return $query;
    }
}
