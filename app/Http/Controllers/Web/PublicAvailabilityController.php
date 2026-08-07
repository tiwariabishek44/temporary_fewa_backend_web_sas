<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AvailabilityNetwork;
use App\Services\Availability\AvailabilityMapService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/**
 * Public web page(s) for the Availability Networks module (Phase 3, Task 3):
 * an index of published networks and a per-network Nepal district
 * choropleth + district-wise list, backed by AvailabilityMapService's
 * published+available aggregates. Gated by `module:availability_networks`
 * on the route group (404 when the module is off).
 *
 * Draft/closed networks 404 here even though they're routable by slug —
 * only `published` networks are publicly visible, mirroring
 * TenantCustomPageController's draft-must-not-be-reachable rule.
 */
class PublicAvailabilityController extends Controller
{
    public function index(): View
    {
        $networks = AvailabilityNetwork::query()
            ->where('status', 'published')
            ->orderBy('title_en')
            ->get();

        return view('public.availability.index', [
            'networks' => $networks,
        ]);
    }

    public function show(AvailabilityNetwork $network): View
    {
        abort_unless($network->status === 'published', 404);

        $svc = app(AvailabilityMapService::class);
        $counts = $svc->districtCounts($network);
        $summary = $svc->districtSummary($network);

        return view('public.availability.show', [
            'network' => $network,
            'counts' => $counts,
            'summary' => $summary,
            'paths' => config('nepal-districts'),
        ]);
    }

    /**
     * Phase 3, Task 4: lazy per-district provider list for the map drill-down.
     * Lean web-AJAX (bare `{items: [...]}`, NOT the API envelope) — mirrors
     * FormLocationController, the sibling public JSON endpoint. Anonymous,
     * module-gated (route group), throttled (route definition).
     */
    public function districts(AvailabilityNetwork $network, string $code): JsonResponse
    {
        abort_unless($network->status === 'published', 404);

        $items = app(AvailabilityMapService::class)->providersForDistrict($network, strtoupper($code));

        return response()->json(['items' => $items]);
    }
}
