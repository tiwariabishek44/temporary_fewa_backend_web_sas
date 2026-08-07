<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Services\Medicines\SupplierDirectoryService;
use App\Support\Medicines\CatalogVisibility;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The public medicine catalog (spec §9).
 *
 * ## Route gates live on the routes, not here
 * Each action's §7.3 flag is `medicines.visible:*` middleware in
 * routes/tenant-web.php, so an off flag 404s before any row is read. The ONE flag
 * this class enforces itself is `brands` — those brands are a sub-list inside
 * pages the viewer is otherwise entitled to (a generic, a company), which no
 * route gate can express. It is enforced by NOT LOADING the relation: a `@if` in
 * the view would still have pulled the rows out of the database, and "rendered"
 * is not the same as "reachable".
 */
class MedicinesPageController extends Controller
{
    public function __construct(private readonly SupplierDirectoryService $suppliers) {}

    /**
     * `/medicines` — the library. GENERIC-FIRST (§9).
     *
     * ## The flip
     * This page listed BRANDS against an empty `medicines` table. It now searches
     * the 1,852 DIMS generics — the content NCDA actually has, and "a public drug
     * reference no one else in Nepal publishes" (§1). Brands are reached FROM a
     * generic, or from a company page.
     *
     * ## `?unit=` retires from this page — deliberately
     * A unit (Tablet/Strip/Box) is a fact about a BRAND's price row: §5.1 defines
     * it as a dispensing unit. Filtering a library of MOLECULES by it is
     * meaningless, so the filter retires with the brand list it belonged to.
     * `?therapeutic=` survives the flip unchanged (a generic-level fact) and
     * `?systemic=` joins it — the DIMS tree is the natural axis of a generic
     * library. The brand-scoped `?unit=` filter still exists on the API brand list,
     * where it means something.
     */
    public function index(Request $request): View
    {
        $query = Generic::query()
            ->where('is_active', true)
            // Table-qualified: primaryTherapeutic is a HasOneThrough that JOINs
            // generic_therapeutic, so a bare `id` in the select is ambiguous
            // (MySQL 1052 → 500). Do not shorten to `relation:id,name`.
            ->with([
                'primaryTherapeutic' => fn ($t) => $t->select(
                    'therapeutics.id',
                    'therapeutics.name',
                    'therapeutics.slug',
                    'therapeutics.systemic_id',
                ),
                'pregnancyCategory:id,code',
            ]);

        $showBrands = CatalogVisibility::allows(CatalogVisibility::BRANDS, $request);

        // A brand count is a fact about brands (§7.3), so it is not even COUNTED
        // for a viewer the flag withholds them from.
        if ($showBrands) {
            $query->withCount(['medicines' => fn ($m) => $m->published()]);
        }

        if ($q = $request->query('q')) {
            $escaped = addcslashes((string) $q, '%_\\');
            $query->where('name', 'like', '%'.$escaped.'%');
        }

        // Canonical filters are SLUGS. This is a public, shareable, crawlable URL —
        // a sequential database PK in it is an enumeration surface and means
        // nothing once the row moves environments.
        //
        // Both slug columns are UNIQUE, so each EXISTS subquery is one index seek,
        // and an unknown slug matches no row: the page returns NOTHING rather than
        // silently falling back to the unfiltered list a visitor believes is
        // filtered.
        //
        // Matched against ALL of a generic's classes, not only the primary one
        // (§4.1.2) — a drug whose SECOND class is "Antacids" must not vanish from
        // the Antacids filter.
        //
        // @deprecated ?therapeutic_id= / ?systemic_id= — still honoured so
        // bookmarked and already-indexed URLs keep resolving. The <select>s below
        // no longer emit them.
        if ($therapeutic = $this->slugParam($request, 'therapeutic')) {
            $query->whereHas('therapeutics', fn ($t) => $t->where('therapeutics.slug', $therapeutic));
        } elseif ($therapeuticId = $request->query('therapeutic_id')) {
            $query->whereHas('therapeutics', fn ($t) => $t->where('therapeutics.id', (int) $therapeuticId));
        }

        if ($systemic = $this->slugParam($request, 'systemic')) {
            $query->whereHas('therapeutics.systemic', fn ($s) => $s->where('systemics.slug', $systemic));
        } elseif ($systemicId = $request->query('systemic_id')) {
            $query->whereHas('therapeutics', fn ($t) => $t->where('systemic_id', (int) $systemicId));
        }

        $therapeutics = Therapeutic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']);
        $systemics = Systemic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']);

        return view('frontend.medicines.index', [
            'generics' => $query->orderBy('name')->paginate(24)->withQueryString(),
            'therapeutics' => $therapeutics,
            'systemics' => $systemics,
            'q' => $request->query('q', ''),
            // The <select>s emit slugs, so the selected marker is a slug. A visitor
            // arriving on a legacy ?therapeutic_id= URL still gets the right option
            // highlighted: the id is mapped back off the collection already loaded
            // above, so this costs no extra query.
            'selectedTher' => $this->selectedSlug($request, 'therapeutic', 'therapeutic_id', $therapeutics),
            'selectedSys' => $this->selectedSlug($request, 'systemic', 'systemic_id', $systemics),
            'showBrands' => $showBrands,
        ]);
    }

    /**
     * A query param is usable as a slug only when it arrives as a non-empty string.
     * `?therapeutic[]=x` hands us an array, which must be ignored rather than cast.
     */
    private function slugParam(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The slug to mark selected: the canonical param when present, otherwise the slug
     * belonging to the deprecated id — resolved from the already-loaded options.
     *
     * @param  Collection<int, Therapeutic|Systemic>  $options
     */
    private function selectedSlug(Request $request, string $slugKey, string $idKey, Collection $options): ?string
    {
        if ($slug = $this->slugParam($request, $slugKey)) {
            return $slug;
        }

        $id = $request->query($idKey);

        return is_numeric($id) ? $options->firstWhere('id', (int) $id)?->slug : null;
    }

    public function show(Request $request, string $slug): View
    {
        $medicine = Medicine::query()
            ->where('slug', $slug)
            ->published()
            ->with([
                'company',
                'generic.primaryTherapeutic.systemic',
                'generic.indications',
                'prices.tier',
                'prices.unit',
            ])
            ->firstOrFail();

        return view('frontend.medicines.show', [
            'medicine' => $medicine,
            // The "who stocks this?" link, gated by the SAME flag as the page it
            // points at — so the CTA can never advertise a 404.
            'showSuppliers' => CatalogVisibility::allows(CatalogVisibility::SUPPLIER_DIRECTORY, $request),
        ]);
    }

    /**
     * `/medicines/{slug}/suppliers` (§9) — who stocks this brand.
     *
     * The PAGE is gated by `medicines.visible:supplier_directory`; the PHONE
     * NUMBERS are gated separately inside SupplierDirectoryService, per §7.3's
     * explicit "and, separately, whether phone numbers are shown to anonymous
     * visitors or require login".
     *
     * The brand must also be `published()`: a supplier list must not become a back
     * door for confirming that an unpublished brand exists.
     */
    public function suppliers(Request $request, string $slug): View
    {
        $medicine = Medicine::query()
            ->where('slug', $slug)
            ->published()
            ->with(['company:id,name,slug', 'generic:id,name,slug'])
            ->firstOrFail();

        $result = $this->suppliers->forMedicine($medicine, $request, 20);

        return view('frontend.medicines.suppliers', [
            'medicine' => $medicine,
            'suppliers' => $result['items'],
            'paginator' => $result['paginator'],
            'contactsRequireLogin' => $result['contacts_require_login'],
        ]);
    }

    public function generic(Request $request, string $slug): View
    {
        $showBrands = CatalogVisibility::allows(CatalogVisibility::BRANDS, $request);

        $with = [
            'therapeutics.systemic',
            'pregnancyCategory',
            'indications',
        ];

        // THE GATE: the relation is not loaded at all when the flag withholds
        // brands, so the query never runs and the view has nothing to leak.
        if ($showBrands) {
            $with['medicines'] = fn ($q) => $q->published()
                ->with(['company:id,name,slug', 'prices.tier', 'prices.unit']);
        }

        $generic = Generic::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with($with)
            ->firstOrFail();

        return view('frontend.medicines.generic', [
            'generic' => $generic,
            'showBrands' => $showBrands,
        ]);
    }

    public function company(Request $request, string $slug): View
    {
        $company = Company::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        // A company page IS largely a list of that company's brands (§9: "If
        // unlinked → the company's full medicine list"). The `brands` flag
        // therefore decides whether this page has a BODY — but not whether it
        // EXISTS: `companies` is its own flag, and a tenant may legitimately
        // publish company pages while withholding the brand catalog.
        $showBrands = CatalogVisibility::allows(CatalogVisibility::BRANDS, $request);

        $medicines = $showBrands
            ? $company->medicines()
                ->published()
                ->with(['generic:id,name,slug', 'prices.tier', 'prices.unit'])
                ->orderBy('name')
                ->paginate(15)
                ->withQueryString()
            : null;

        return view('frontend.medicines.company', compact('company', 'medicines', 'showBrands'));
    }
}
