<?php

namespace App\Support\Messaging;

use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class SmsRecipientQuery
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public static function build(array $filters = []): Builder
    {
        $query = Member::query()
            ->with([
                'user',
                'membershipType',
                'currentMembershipTerm',
            ])
            ->whereHas('user');

        self::applyPhoneFilter($query, Arr::get($filters, 'with_phone_only', true));
        self::applyTypeFilter($query, Arr::get($filters, 'types', []));
        self::applyStateFilter($query, Arr::get($filters, 'states', []));
        self::applyActiveFilter($query, Arr::get($filters, 'active_only', false));
        self::applySearchFilter($query, Arr::get($filters, 'search'));

        return $query->orderBy('members.id');
    }

    private static function applyPhoneFilter(Builder $query, bool $withPhoneOnly): void
    {
        if (! $withPhoneOnly) {
            return;
        }

        $query->whereHas('user', fn (Builder $userQuery): Builder => $userQuery->whereNotNull('phone')->where('phone', '!=', ''));
    }

    /**
     * @param  array<int, mixed>|string|null  $types
     */
    private static function applyTypeFilter(Builder $query, string|array|null $types): void
    {
        $types = array_filter(array_map('intval', (array) $types));

        if ($types === []) {
            return;
        }

        $query->whereIn('members.membership_type_id', $types);
    }

    /**
     * @param  array<int, string>|string|null  $states
     */
    private static function applyStateFilter(Builder $query, string|array|null $states): void
    {
        $states = array_values(array_filter(array_map('strtolower', (array) $states)));

        if ($states === []) {
            return;
        }

        $query->whereHas('currentMembershipTerm', function (Builder $termQuery) use ($states): void {
            $termQuery->whereIn('status', $states);
        });
    }

    private static function applyActiveFilter(Builder $query, bool $activeOnly): void
    {
        if (! $activeOnly) {
            return;
        }

        $query->where('members.is_active', true);
    }

    private static function applySearchFilter(Builder $query, ?string $search): void
    {
        $search = trim((string) $search);

        if ($search === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($search): void {
            $builder->whereHas('user', function (Builder $userQuery) use ($search): void {
                $userQuery->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%');
            })->orWhereHas('latestMembershipRequest', function (Builder $requestQuery) use ($search): void {
                $requestQuery->where('name', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%');
            });
        });
    }
}
