<?php

namespace App\Http\Resources\Api\V1\Medicines;

use App\Models\CompanyClaim;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An identity claim as its owner sees it (Appendix B, `me/medicines/company-claims`).
 *
 * §6.3: the IDENTITY verb ("this business IS Magnus Pharma") — a distinct table
 * and a distinct resource from the supply claim (MyMedicineClaimResource).
 *
 * The NCDA client declares this call `Future<void>` and never reads the body —
 * BUT it still runs `parseJsonMap`, so `data` must be a JSON OBJECT. Returning
 * `204`, an empty body, or `data: null` makes a successful claim surface as
 * `COMPANY_CLAIM_FAILED`. Hence a real resource rather than an empty envelope.
 *
 * There is deliberately no auto-approve shape to represent: company claims are
 * ALWAYS queued (§7.2), so `status` is always `pending` on this path.
 *
 * @mixin CompanyClaim
 */
class MyCompanyClaimResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'company' => $this->whenLoaded('company', fn () => $this->company ? [
                'id' => (int) $this->company->id,
                'name' => $this->company->name,
                'slug' => $this->company->slug,
            ] : null),
            'status' => $this->status,
            'reject_reason' => $this->reject_reason,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
        ];
    }
}
