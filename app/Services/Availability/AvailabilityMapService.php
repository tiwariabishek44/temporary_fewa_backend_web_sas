<?php

namespace App\Services\Availability;

use App\Models\AvailabilityNetwork;
use App\Support\Cache\TenantCache;
use Illuminate\Support\Facades\DB;

/**
 * Aggregation service powering the public availability map/list (Phase 3):
 * per-district counts for the map's choropleth/markers, a per-district
 * summary for the list headers, and the lazy per-district provider list
 * shown when a district is clicked. Reads only the PUBLISHED columns
 * (`is_published` / `is_available` / `custom_fields`) — the moderation
 * queue's `pending` slot is never surfaced here.
 *
 * Also powers the admin reports dashboard (Phase 5): coverageStats() (gap
 * analysis across active districts) and submissionFunnel() (moderation
 * queue counts + time-to-approval).
 *
 * Mirrors App\Services\Admin\LocationAnalyticsService::memberCountsByDistrict
 * for the cached-aggregate pattern (bare TenantCache key, no manual prefix).
 */
class AvailabilityMapService
{
    private const CACHE_TTL = 300; // 5 minutes

    /**
     * Published + available submission counts keyed by district code, e.g.
     * ['KATHMANDU' => 3, ...]. Cached 5 minutes per network; call bust()
     * after any moderation action that can change published counts.
     *
     * Restricted to ACTIVE districts (`districts.is_active`) so it shares one
     * definition of "the tenant's active geography" with coverageStats() — a
     * district an admin has deactivated (LocationSettings::toggleDistrict) is
     * dropped from BOTH, so the public rail's numerator (providers) can never
     * contradict its denominator (districts). Without this filter the index's
     * `providers_available` (this method) and `districts_covered/total`
     * (coverageStats, already active-only) drift apart the moment a populated
     * district is deactivated — e.g. "0 of 76 districts · 3 pharmacies".
     *
     * @return array<string, int>
     */
    public function districtCounts(AvailabilityNetwork $network): array
    {
        return TenantCache::remember(
            "availability:{$network->id}:district_counts",
            self::CACHE_TTL,
            function () use ($network) {
                return DB::table('availability_submissions')
                    ->join('districts', 'availability_submissions.district_id', '=', 'districts.id')
                    ->where('availability_submissions.network_id', $network->id)
                    ->where('availability_submissions.is_published', true)
                    ->where('availability_submissions.is_available', true)
                    ->where('districts.is_active', true)
                    ->whereNotNull('availability_submissions.district_id')
                    ->select('districts.code', DB::raw('COUNT(*) as count'))
                    ->groupBy('districts.code')
                    ->pluck('count', 'code')
                    ->toArray();
            }
        );
    }

    /**
     * Per-district summary for the public list headers: every ACTIVE district
     * with at least one published submission, with both the available-only and
     * total-published counts so the UI can show "3 of 5 available" style
     * copy. NOT cached — read once per page load, not per click.
     *
     * The `districts.is_active` filter keeps this list in lock-step with the
     * choropleth (districtCounts) on the same map page: a deactivated district
     * disappears from both at once, never coloured-but-unlisted or vice versa.
     *
     * @return array<int, array{code: string|null, name_en: string, name_ne: string|null, province_id: int, available_count: int, total_count: int}>
     */
    public function districtSummary(AvailabilityNetwork $network): array
    {
        return DB::table('availability_submissions')
            ->join('districts', 'availability_submissions.district_id', '=', 'districts.id')
            ->where('availability_submissions.network_id', $network->id)
            ->where('availability_submissions.is_published', true)
            ->where('districts.is_active', true)
            ->whereNotNull('availability_submissions.district_id')
            ->select(
                'districts.code',
                'districts.name_en',
                'districts.name_ne',
                'districts.province_id',
                DB::raw('SUM(CASE WHEN availability_submissions.is_available = 1 THEN 1 ELSE 0 END) as available_count'),
                DB::raw('COUNT(*) as total_count')
            )
            ->groupBy('districts.id', 'districts.code', 'districts.name_en', 'districts.name_ne', 'districts.province_id')
            ->orderBy('districts.name_en')
            ->get()
            ->map(fn ($row) => [
                'code' => $row->code,
                'name_en' => $row->name_en,
                'name_ne' => $row->name_ne,
                'province_id' => (int) $row->province_id,
                'available_count' => (int) $row->available_count,
                'total_count' => (int) $row->total_count,
            ])
            ->all();
    }

    /**
     * Published providers within a single ACTIVE district, available-first then
     * by name — the payload for the "click a district" drill-down. Lazy/uncached
     * (called on demand, not on every map render).
     *
     * The `districts.is_active` filter keeps the drill-down consistent with the
     * map/list that launches it: a deactivated district is no longer plotted or
     * listed, so its providers must not leak through a direct code lookup.
     *
     * @return array<int, array{business_name: string, is_available: bool, custom_fields: array, district_name: string}>
     */
    public function providersForDistrict(AvailabilityNetwork $network, string $code): array
    {
        return DB::table('availability_submissions')
            ->join('districts', 'availability_submissions.district_id', '=', 'districts.id')
            ->where('availability_submissions.network_id', $network->id)
            ->where('availability_submissions.is_published', true)
            ->where('districts.is_active', true)
            ->where('districts.code', strtoupper($code))
            ->select(
                'availability_submissions.business_name',
                'availability_submissions.is_available',
                'availability_submissions.custom_fields',
                'districts.name_en as district_name'
            )
            ->orderByDesc('availability_submissions.is_available')
            ->orderBy('availability_submissions.business_name')
            ->get()
            ->map(fn ($row) => [
                'business_name' => $row->business_name,
                'is_available' => (bool) $row->is_available,
                'custom_fields' => $row->custom_fields ? json_decode($row->custom_fields, true) : [],
                'district_name' => $row->district_name,
            ])
            ->all();
    }

    /**
     * District coverage gap analysis for the admin reports dashboard (Phase
     * 5): how many active districts have at least one published+available
     * submission vs. how many have none. Cached 5 minutes per network.
     *
     * Mirrors LocationAnalyticsService::districtAnalytics's leftJoin pattern
     * so districts with zero submissions still appear (needed for the gap
     * list) instead of being dropped by an inner join.
     *
     * @return array{total_districts: int, covered_districts: int, coverage_pct: float, gap_districts: array<int, array{code: string|null, name_en: string, name_ne: string|null}>}
     */
    public function coverageStats(AvailabilityNetwork $network): array
    {
        return TenantCache::remember(
            "availability:{$network->id}:coverage",
            self::CACHE_TTL,
            function () use ($network) {
                $rows = DB::table('districts')
                    ->leftJoin('availability_submissions', function ($join) use ($network) {
                        $join->on('availability_submissions.district_id', '=', 'districts.id')
                            ->where('availability_submissions.network_id', $network->id)
                            ->where('availability_submissions.is_published', true)
                            ->where('availability_submissions.is_available', true);
                    })
                    ->where('districts.is_active', true)
                    ->select(
                        'districts.code',
                        'districts.name_en',
                        'districts.name_ne',
                        DB::raw('COUNT(availability_submissions.id) as submission_count')
                    )
                    ->groupBy('districts.id', 'districts.code', 'districts.name_en', 'districts.name_ne')
                    ->orderBy('districts.name_en')
                    ->get();

                $total = $rows->count();
                $covered = $rows->filter(fn ($row) => (int) $row->submission_count > 0)->count();

                $gapDistricts = $rows
                    ->filter(fn ($row) => (int) $row->submission_count === 0)
                    ->map(fn ($row) => [
                        'code' => $row->code,
                        'name_en' => $row->name_en,
                        'name_ne' => $row->name_ne,
                    ])
                    ->values()
                    ->all();

                return [
                    'total_districts' => $total,
                    'covered_districts' => $covered,
                    'coverage_pct' => $total > 0 ? round($covered / $total * 100, 1) : 0.0,
                    'gap_districts' => $gapDistricts,
                ];
            }
        );
    }

    /**
     * Submission moderation funnel for the admin reports dashboard (Phase
     * 5): counts by status plus the average time-to-approval. Cached 5
     * minutes per network.
     *
     * @return array{pending: int, approved: int, rejected: int, total: int, avg_approval_hours: float|null}
     */
    public function submissionFunnel(AvailabilityNetwork $network): array
    {
        return TenantCache::remember(
            "availability:{$network->id}:funnel",
            self::CACHE_TTL,
            function () use ($network) {
                $counts = DB::table('availability_submissions')
                    ->where('network_id', $network->id)
                    ->select('status', DB::raw('COUNT(*) as count'))
                    ->groupBy('status')
                    ->pluck('count', 'status');

                $pending = (int) ($counts['pending'] ?? 0);
                $approved = (int) ($counts['approved'] ?? 0);
                $rejected = (int) ($counts['rejected'] ?? 0);

                $avgHours = DB::table('availability_submissions')
                    ->where('network_id', $network->id)
                    ->where('status', 'approved')
                    ->whereNotNull('submitted_at')
                    ->whereNotNull('approved_at')
                    ->selectRaw('AVG(TIMESTAMPDIFF(HOUR, submitted_at, approved_at)) as avg_hours')
                    ->value('avg_hours');

                return [
                    'pending' => $pending,
                    'approved' => $approved,
                    'rejected' => $rejected,
                    'total' => $pending + $approved + $rejected,
                    'avg_approval_hours' => $avgHours !== null ? round((float) $avgHours, 1) : null,
                ];
            }
        );
    }

    /**
     * Invalidate the cached district counts for a network — called after any
     * moderation action (approve/reject/unpublish/scrub) that can change
     * which submissions count as published+available.
     */
    public function bust(int $networkId): void
    {
        TenantCache::forget("availability:{$networkId}:district_counts");
        TenantCache::forget("availability:{$networkId}:coverage");
        TenantCache::forget("availability:{$networkId}:funnel");
    }
}
