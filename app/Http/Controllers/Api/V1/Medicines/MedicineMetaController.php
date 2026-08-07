<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PregnancyCategory;
use App\Models\PriceTier;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Models\Unit;
use App\Services\Medicines\MedicineCatalogSettings;
use App\Support\Api\ApiResponse;
use App\Support\Cache\TenantCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * `GET /api/v1/medicines/meta` (spec §10) — "units, tiers, pregnancy categories,
 * systems tree".
 *
 * `forms` + `pack_sizes` retired here: they folded into `units` (and the pack
 * quantity into `medicine_prices.qty`).
 *
 * ## Wave 3 shape fixes — three keys the client reads and the server never sent
 * Found by reading the client rather than the spec (`CatalogMeta.fromJson`):
 *
 *   - **`tiers`** — the client reads `tiers`; the server shipped `price_tiers`.
 *     The add-brand form locates the MRP tier through this list, so with the key
 *     missing `mrpTier` is null and "MRP is compulsory" (§5.3) cannot be enforced
 *     against a real id. `price_tiers` is KEPT alongside it: that is what the
 *     shipped v1 build reads, and this endpoint is live.
 *   - **`pregnancy_categories`** — §10 names it; nothing emitted it.
 *   - **`systems`** — §10 names it; Appendix B decision #6 rules that it EMBEDS
 *     `therapeutics[]` at each node, so one call serves the whole browse tree.
 *
 * The flat `therapeutics` list and `top_companies` are also kept — additive only,
 * because the shipped app reads them.
 *
 * ## Why no visibility flag
 * Lookups only: unit names, tier labels, the therapeutic tree. It carries no
 * generic, brand, company or supplier row, so none of the six §7.3 flags has an
 * opinion about it, and the client needs it to render even an empty state.
 *
 * Cache key bumped v2 → v3: a warm cache must not keep serving the old shape
 * after deploy.
 */
class MedicineMetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $payload = TenantCache::remember('medicines:meta:v3', now()->addMinutes(5), function (): array {
            $tiers = PriceTier::query()->ordered()->get(['id', 'key', 'label', 'sort_order'])->all();

            return [
                'units' => Unit::query()->active()->ordered()
                    ->get(['id', 'name', 'slug'])->all(),

                // Two keys, ONE list. `tiers` is canonical (the v2 client);
                // `price_tiers` is the shipped v1 spelling and stays until that
                // build is retired.
                'tiers' => $tiers,
                'price_tiers' => $tiers,

                // §7.5 — which tiers the add-brand form pre-selects. The Waves 1-2
                // spec deferred this setting to Wave 3 precisely so it would land
                // with the consumer that reads it. Tier KEYS, never ids:
                // `price_tiers.key` is the identifier that is stable across
                // environments.
                'default_price_tiers' => MedicineCatalogSettings::defaultPriceTiers(),

                'pregnancy_categories' => PregnancyCategory::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')->orderBy('id')
                    ->get(['id', 'code', 'note', 'sort_order'])->all(),

                'systems' => $this->systemsTree(),

                // Flat class list — retained for the shipped build, which has no
                // tree UI and filters straight off this.
                'therapeutics' => Therapeutic::query()
                    ->where('is_active', true)
                    ->with('systemic:id,name')
                    ->orderBy('name')
                    ->get(['id', 'name', 'slug', 'systemic_id'])
                    ->map(fn ($t) => [
                        'id' => $t->id,
                        'name' => $t->name,
                        'slug' => $t->slug,
                        'systemic_name' => $t->systemic?->name,
                    ])->all(),

                'top_companies' => Company::query()
                    ->where('is_active', true)
                    ->withCount(['medicines' => fn ($q) => $q->published()])
                    ->orderByDesc('medicines_count')
                    ->orderBy('name')
                    ->limit(10)
                    ->get(['id', 'name', 'slug'])
                    ->all(),
            ];
        });

        return ApiResponse::success($payload);
    }

    /**
     * The System → Subsystem* → Therapeutic tree (Appendix B decision #6).
     *
     * TWO queries, then assembled in memory. An eager-load chain
     * (`with('children.children…')`) cannot express §3's "recursive, up to 3
     * levels deep" without hardcoding the depth — and if DIMS ever nests deeper it
     * would silently TRUNCATE the tree rather than fail. DIMS ships 128 nodes
     * across 19 roots, so loading them all and linking them here is both cheaper
     * and depth-agnostic.
     *
     * @return list<array<string, mixed>>
     */
    private function systemsTree(): array
    {
        /** @var Collection<int, Systemic> $systems */
        $systems = Systemic::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'parent_id']);

        $therapeuticsBySystem = Therapeutic::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'systemic_id'])
            ->groupBy('systemic_id');

        // Keyed by parent id, with the ROOTS under 0. Not Collection::groupBy():
        // it casts keys to string, so a null parent lands under '' and reads back
        // only via a bare-'' lookup — an invitation to a subtle miss. An explicit
        // int key makes "0 = root" the stated contract of this map.
        $childrenByParent = [];

        foreach ($systems as $system) {
            $childrenByParent[(int) $system->parent_id][] = $system;
        }

        $build = function (int $parentId) use (&$build, $childrenByParent, $therapeuticsBySystem): array {
            return array_map(
                fn (Systemic $system): array => [
                    'id' => $system->id,
                    'name' => $system->name,
                    'slug' => $system->slug,
                    'children' => $build((int) $system->id),
                    'therapeutics' => $therapeuticsBySystem->get($system->id, collect())
                        ->map(fn (Therapeutic $t): array => [
                            'id' => $t->id,
                            'name' => $t->name,
                            'slug' => $t->slug,
                        ])->values()->all(),
                ],
                $childrenByParent[$parentId] ?? [],
            );
        };

        return $build(0);
    }
}
