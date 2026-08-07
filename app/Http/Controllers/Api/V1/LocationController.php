<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Support\Api\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function provinces(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $provinces = Province::query()
            ->where('is_active', true)
            ->when($validated['q'] ?? null, fn (Builder $q, string $term) => $this->applySearch($q, $term))
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ne']);

        return ApiResponse::success(
            ['items' => $provinces],
            ['count' => $provinces->count()],
        );
    }

    public function districts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $districts = District::query()
            ->where('province_id', $validated['province_id'])
            ->where('is_active', true)
            ->when($validated['q'] ?? null, fn (Builder $q, string $term) => $this->applySearch($q, $term))
            ->orderBy('name_en')
            ->get(['id', 'province_id', 'name_en', 'name_ne', 'code']);

        return ApiResponse::success(
            ['items' => $districts],
            ['count' => $districts->count()],
        );
    }

    public function localLevels(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $localLevels = LocalLevel::query()
            ->where('district_id', $validated['district_id'])
            ->where('is_active', true)
            ->when($validated['q'] ?? null, fn (Builder $q, string $term) => $this->applySearch($q, $term))
            ->orderBy('name_en')
            ->get(['id', 'district_id', 'name_en', 'name_ne', 'type']);

        return ApiResponse::success(
            ['items' => $localLevels],
            ['count' => $localLevels->count()],
        );
    }

    /**
     * Match the search term against both the English and Nepali name so the
     * mobile cascade works regardless of the user's keyboard / locale.
     */
    private function applySearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($term) {
            $sub->where('name_en', 'like', "%{$term}%")
                ->orWhere('name_ne', 'like', "%{$term}%");
        });
    }
}
