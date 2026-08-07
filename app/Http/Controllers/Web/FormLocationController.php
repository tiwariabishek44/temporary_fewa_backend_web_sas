<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\LocalLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public JSON endpoints that drive the location-field cascade on a public form.
 * Anonymous, module-gated, throttled. The response shape is the minimal
 * `{items: [{id, name}]}` the vanilla forms-public.js consumes (name localized
 * to the current request locale, falling back to English).
 *
 * Distinct from the authed API\V1\LocationController (envelope + search) — this
 * is a lean, unauthenticated surface scoped to the public form cascade only.
 */
class FormLocationController extends Controller
{
    public function districts(Request $request): JsonResponse
    {
        $provinceId = (int) $request->query('province');

        if ($provinceId <= 0) {
            return response()->json(['items' => []]);
        }

        $items = District::query()
            ->where('province_id', $provinceId)
            ->where('is_active', true)
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ne']);

        return response()->json(['items' => $this->shape($items)]);
    }

    public function localLevels(Request $request): JsonResponse
    {
        $districtId = (int) $request->query('district');

        if ($districtId <= 0) {
            return response()->json(['items' => []]);
        }

        $items = LocalLevel::query()
            ->where('district_id', $districtId)
            ->where('is_active', true)
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ne']);

        return response()->json(['items' => $this->shape($items)]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \Illuminate\Database\Eloquent\Model>  $items
     * @return array<int, array{id: int, name: string}>
     */
    private function shape($items): array
    {
        $ne = app()->getLocale() === 'ne';

        return $items->map(fn (Model $row): array => [
            'id' => $row->id,
            'name' => ($ne ? $row->name_ne : null) ?: $row->name_en,
        ])->all();
    }
}
