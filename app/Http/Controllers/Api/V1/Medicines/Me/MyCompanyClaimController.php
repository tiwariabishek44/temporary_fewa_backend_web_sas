<?php

namespace App\Http\Controllers\Api\V1\Medicines\Me;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\MyCompanyClaimResource;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Services\Medicines\CompanyClaimService;
use App\Services\Medicines\Exceptions\CapabilityDeniedException;
use App\Services\Medicines\MarketBusinessResolver;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `POST me/medicines/company-claims` — the IDENTITY claim (§6.3): "this business
 * IS Magnus Pharma".
 *
 * A separate verb and a separate table from the supply claim
 * (MyMedicineClaimController), and deliberately a separate endpoint: approving
 * this grants the right to add and edit brands under a whole company, which is
 * why §7.2 makes it ALWAYS queued and never auto-approvable.
 *
 * Appendix B lists only the POST — there is no `GET me/medicines/company-claims`
 * and the client calls none, so none is built. The claim's outcome reaches the
 * member through the notification listeners Wave 1 shipped.
 */
class MyCompanyClaimController extends Controller
{
    public function __construct(
        private readonly MarketBusinessResolver $businesses,
        private readonly CompanyClaimService $claims,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $business = $this->businesses->forUser((int) $request->user()->id);

        if ($business === null) {
            throw CapabilityDeniedException::noBusiness();
        }

        $data = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
        ]);

        $company = Company::query()->findOrFail($data['company_id']);

        // The capability gate, the "already claimed" checks (both directions) and
        // the always-queue rule all live in the service.
        $claim = $this->claims->submit($business, $company);

        return ApiResponse::success(
            MyCompanyClaimResource::make($this->load($claim))->resolve($request),
            [],
            201,
        );
    }

    private function load(CompanyClaim $claim): CompanyClaim
    {
        return $claim->loadMissing(['company:id,name,slug']);
    }
}
