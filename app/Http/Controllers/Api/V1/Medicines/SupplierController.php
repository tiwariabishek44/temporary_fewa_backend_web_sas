<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Models\Medicine;
use App\Services\Medicines\SupplierDirectoryService;
use App\Support\Api\ApiResponse;
use App\Support\Medicines\SupplierEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /api/v1/medicines/brands/{slug}/suppliers` (spec §10) — who stocks this
 * brand, contacts redacted per Settings §7.3.
 *
 * ## Gates, in order
 *  1. `module:medicines`            — tenant has the module at all
 *  2. `medicines.visible:supplier_directory` — anonymous visitors allowed?
 *  3. `published()` below           — the BRAND itself must be public
 *  4. SupplierDirectoryService      — the phone gate, per row
 *
 * (3) is not redundant with (2): the directory flag can be ON while this
 * particular brand is a pending member submission, and a supplier list is a
 * back door to confirming that an unpublished brand exists.
 *
 * ## `email` is absent from every row — deliberately
 * NEITHER directory table has an email column (`business_listings` and
 * `ncda_business_listings` both carry `phone_primary` and nothing else
 * contactable; verified against database/schema/tenant-schema.sql). The frozen
 * contract names `phone` and `email` together, but only one of them exists in
 * this schema. The mobile client already tolerates an absent `email` — its
 * `canEmail` simply stays false — so no client change is needed. Recorded here
 * because the contract reads as though both fields ship.
 */
class SupplierController extends Controller
{
    public function __construct(private readonly SupplierDirectoryService $suppliers) {}

    public function index(Request $request, string $slug): JsonResponse
    {
        $medicine = Medicine::query()
            ->where('slug', $slug)
            ->published()
            ->firstOrFail();

        // House clamp (see tests/Feature/Api/V1/PageSizeClampTest.php): neither an
        // unbounded page nor a pathologically small one.
        $pageSize = max(5, min((int) $request->integer('page_size', 20), 50));

        $result = $this->suppliers->forMedicine($medicine, $request, $pageSize);

        return ApiResponse::paginated(
            [
                'items' => array_map(
                    static fn (SupplierEntry $entry): array => $entry->toArray(),
                    $result['items'],
                ),
                'brand' => [
                    'id' => $medicine->id,
                    'name' => $medicine->name,
                    'slug' => $medicine->slug,
                ],
            ],
            $result['paginator'],
            [
                // Appendix B decision #4: ONE spelling of the redaction signal,
                // on `meta`, list-level. The five other spellings the client used
                // to sniff for are deliberately not emitted.
                'contacts_redacted' => $result['contacts_redacted'],
                'contacts_require_login' => $result['contacts_require_login'],
                'page_size' => $result['paginator']->perPage(),
            ],
        );
    }
}
