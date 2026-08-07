<?php

namespace App\Services\Admin;

use App\Models\District;
use App\Models\Member;
use App\Support\Cache\TenantCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LocationAnalyticsService
{
    private const CACHE_TTL = 300; // 5 minutes

    /**
     * Member counts keyed by district code.
     *
     * @return array<string, int>
     */
    public function memberCountsByDistrict(): array
    {
        return TenantCache::remember('location_analytics.district_counts', self::CACHE_TTL, function () {
            return DB::table('members')
                ->join('districts', 'members.district_id', '=', 'districts.id')
                ->whereNotNull('members.district_id')
                ->where('members.is_active', true)
                ->select('districts.code', DB::raw('COUNT(*) as count'))
                ->groupBy('districts.code')
                ->pluck('count', 'code')
                ->toArray();
        });
    }

    /**
     * Member counts keyed by province ID.
     *
     * @return array<int, int>
     */
    public function memberCountsByProvince(): array
    {
        return TenantCache::remember('location_analytics.province_counts', self::CACHE_TTL, function () {
            return DB::table('members')
                ->whereNotNull('province_id')
                ->where('is_active', true)
                ->select('province_id', DB::raw('COUNT(*) as count'))
                ->groupBy('province_id')
                ->pluck('count', 'province_id')
                ->toArray();
        });
    }

    public function totalMembersWithLocation(): int
    {
        return TenantCache::remember('location_analytics.total_located', self::CACHE_TTL, function () {
            return Member::query()
                ->where('is_active', true)
                ->whereNotNull('district_id')
                ->count();
        });
    }

    public function totalMembers(): int
    {
        return TenantCache::remember('location_analytics.total_members', self::CACHE_TTL, function () {
            return Member::query()->where('is_active', true)->count();
        });
    }

    /**
     * District-level data with counts and province info for the analytics page.
     */
    public function districtAnalytics(?int $provinceId = null): Collection
    {
        $query = DB::table('districts')
            ->join('provinces', 'districts.province_id', '=', 'provinces.id')
            ->leftJoin('members', function ($join) {
                $join->on('members.district_id', '=', 'districts.id')
                    ->where('members.is_active', true);
            })
            ->where('districts.is_active', true)
            ->when($provinceId, fn ($q) => $q->where('districts.province_id', $provinceId))
            ->select([
                'districts.id',
                'districts.code',
                'districts.name_en',
                'districts.name_ne',
                'districts.province_id',
                'provinces.name_en as province_name',
                DB::raw('COUNT(members.id) as member_count'),
            ])
            ->groupBy('districts.id', 'districts.code', 'districts.name_en', 'districts.name_ne', 'districts.province_id', 'provinces.name_en')
            ->orderByDesc('member_count');

        return $query->get();
    }
}
