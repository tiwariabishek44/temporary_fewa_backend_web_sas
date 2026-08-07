<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\DefinitionResource;
use App\Models\Definition;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * `GET /api/v1/medicines/definitions` (spec §10) — the glossary.
 *
 * ## Shape: FLAT `items[]`, not pre-grouped
 * Appendix B decision #3. Every row carries `group`, `level` and `sort_order`, and
 * the client groups. This matches the house `data.items` envelope; a
 * `groups[{group, items[]}]` payload would be the only list in the API that
 * doesn't.
 *
 * ## NOT paginated
 * 16 seeded terms, and the client asks for the glossary as a whole (it has no
 * cursor plumbing on this call). `meta.count` rather than `meta.cursors`, so
 * nothing implies a second page that will never come.
 *
 * ## NOT sorted by `name`
 * `definitions.name` is deliberately non-unique — `terminology.json` defines
 * "Indication" twice, by design — so name is not a key and not an order. The
 * ladder reads 1→5 by `level`; everything else by `sort_order`. That is what
 * Definition::scopeOrdered() encodes.
 */
class DefinitionController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $definitions = Definition::query()->active()->ordered()->get();

        return ApiResponse::success(
            ['items' => DefinitionResource::collection($definitions)->resolve()],
            ['count' => $definitions->count()],
        );
    }
}
