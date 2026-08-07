<?php

namespace App\Http\Controllers\Api\V1\NcdaBusinessDirectory;

use App\Http\Controllers\Controller;
use App\Http\Resources\NcdaNearbyBusinessResource;
use App\Models\AppSetting;
use App\Models\NcdaBusinessListing;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public nearby-GPS endpoint for the NCDA Business Directory module (fork of
 * NearbyBusinessController).
 *
 * Returns active listings that have GPS coordinates, sorted ascending by
 * straight-line Haversine distance from the caller's position. No radius
 * cutoff — all matching listings are returned (paginated by cursor).
 *
 * $lat and $lng are cast to float before being interpolated into SQL, so
 * they are always a safe numeric literal — not a user-controlled string.
 */
class NearbyNcdaBusinessController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->ensurePublicEnabled();

        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'limit' => ['nullable', 'integer', 'between:5,50'],
            'cursor' => ['nullable', 'string'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 20;

        // Float-cast values are numeric literals in SQL — not injectable.
        $expr = '6371000 * acos(GREATEST(-1, LEAST(1,'
            ." cos(radians({$lat})) * cos(radians(gps_lat))"
            ." * cos(radians(gps_lng) - radians({$lng}))"
            ." + sin(radians({$lat})) * sin(radians(gps_lat))"
            .')))';

        $query = NcdaBusinessListing::active()
            ->with(['province', 'district', 'localLevel'])
            ->whereNotNull('gps_lat')
            ->whereNotNull('gps_lng')
            ->selectRaw("ncda_business_listings.*, ({$expr}) AS distance_m")
            ->orderByRaw($expr)
            ->orderBy('id');

        if (! empty($validated['cursor'])) {
            $decoded = json_decode(base64_decode($validated['cursor'], true), true);
            if (is_array($decoded) && isset($decoded['d'], $decoded['id'])) {
                $lastDist = (float) $decoded['d'];
                $lastId = (int) $decoded['id'];
                // Use whereRaw with the full Haversine expression so the condition
                // lives in WHERE (not HAVING). HAVING without GROUP BY causes
                // ONLY_FULL_GROUP_BY errors in strict MySQL when referencing
                // non-aggregate columns like `id`.
                $query->whereRaw(
                    "({$expr}) > ? OR (({$expr}) = ? AND ncda_business_listings.id > ?)",
                    [$lastDist, $lastDist, $lastId],
                );
            }
        }

        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $page = $rows->take($limit);

        $nextCursor = null;
        if ($hasMore) {
            $last = $page->last();
            $nextCursor = base64_encode(json_encode([
                'd' => (float) $last->distance_m,
                'id' => (int) $last->id,
            ]));
        }

        return ApiResponse::success(
            ['items' => NcdaNearbyBusinessResource::collection($page)->resolve($request)],
            ApiResponse::cursorMeta($nextCursor, null, [
                'count' => $page->count(),
                'centre' => ['lat' => $lat, 'lng' => $lng],
            ]),
        );
    }

    private function ensurePublicEnabled(): void
    {
        $settings = (array) (AppSetting::query()
            ->where('key', 'ncda_business_directory')
            ->first()?->value_json ?? []);

        if (array_key_exists('public_enabled', $settings) && $settings['public_enabled'] === false) {
            abort(404);
        }
    }
}
