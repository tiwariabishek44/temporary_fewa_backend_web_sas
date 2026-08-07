<?php

namespace App\Http\Controllers\Api\V1\Availability;

use App\Http\Controllers\Controller;
use App\Models\AvailabilityNetwork;
use App\Services\Availability\AvailabilityMapService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public (no-auth) read API for the availability map/list — the mobile /
 * external-consumer counterpart to the server-rendered public map page
 * (Phase 3, Task 5). Reuses AvailabilityMapService (Task 2) for the same
 * cached per-district counts / summary / drill-down list the web page renders,
 * so the two surfaces never drift.
 *
 * Routes registered in [tenant-api.php](routes/tenant-api.php) in the PUBLIC
 * throttled v1 group (no `auth:sanctum`), each gated by
 * `module:availability_networks`. Only `published` networks are ever exposed
 * here — but the two surfaces express that differently: an unpublished network
 * 404s on `show`/`districts`, whereas `index` simply omits it (an empty
 * catalogue is a 200 with `{"items": []}`, never a 404, so the mobile home rail
 * can self-hide instead of treating "nothing published yet" as an error).
 */
class PublicAvailabilityController extends Controller
{
    /**
     * Public index of PUBLISHED networks for the mobile home rail: identity +
     * optional cover banner + the coverage headline numbers. Draft/closed
     * networks are simply absent (not a 404) — the client self-hides its
     * section on an empty list, so "no published content" and "module off"
     * both degrade to the same silent no-op.
     *
     * Counts reuse AvailabilityMapService so this never drifts from the map
     * page; both helpers are cached 5 minutes per network.
     */
    public function index(Request $request): JsonResponse
    {
        $isNe = $this->resolveLocale($request) === 'ne';
        $svc = app(AvailabilityMapService::class);

        $networks = AvailabilityNetwork::query()
            ->where('status', 'published')
            ->with('banner')
            ->orderBy('title_en')
            ->get();

        $items = $networks->map(function (AvailabilityNetwork $network) use ($isNe, $svc): array {
            $coverage = $svc->coverageStats($network);

            return [
                'slug' => $network->slug,
                'title' => $network->title($isNe ? 'ne' : 'en'),
                'description' => $isNe
                    ? ($network->description_ne ?: $network->description_en)
                    : $network->description_en,
                'banner_url' => $network->banner?->url(),
                'districts_covered' => (int) $coverage['covered_districts'],
                'districts_total' => (int) $coverage['total_districts'],
                'providers_available' => array_sum($svc->districtCounts($network)),
            ];
        })->values()->all();

        return ApiResponse::success(['items' => $items]);
    }

    public function show(Request $request, AvailabilityNetwork $network): JsonResponse
    {
        abort_unless($network->status === 'published', 404);

        $isNe = $this->resolveLocale($request) === 'ne';
        $svc = app(AvailabilityMapService::class);

        return ApiResponse::success([
            'network' => [
                'slug' => $network->slug,
                'title' => $network->title($isNe ? 'ne' : 'en'),
                'description' => $isNe
                    ? ($network->description_ne ?: $network->description_en)
                    : $network->description_en,
            ],
            'counts' => $svc->districtCounts($network),
            'districts' => $svc->districtSummary($network),
        ]);
    }

    public function districts(Request $request, AvailabilityNetwork $network, string $code): JsonResponse
    {
        abort_unless($network->status === 'published', 404);

        $svc = app(AvailabilityMapService::class);

        return ApiResponse::success([
            'items' => $svc->providersForDistrict($network, strtoupper($code)),
        ]);
    }

    /**
     * Canonical API locale: ?lang=en|ne, defaulting to the app locale.
     * Anything that is not 'ne' collapses to English.
     */
    private function resolveLocale(Request $request): string
    {
        return $request->query('lang', app()->getLocale()) === 'ne' ? 'ne' : 'en';
    }
}
