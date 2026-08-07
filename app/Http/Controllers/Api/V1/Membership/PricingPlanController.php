<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Models\MembershipType;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Backward-compatibility shim for the SaaS Flutter app.
 *
 * The pricing_plans table was removed in the April 2026 cooperative sync;
 * MembershipType.period_months + default_renewal_charge now hold the same
 * information as one synthetic plan per type. This shim continues to serve
 * the same /api/v1/membership/types/{type}/pricing-plans and
 * /api/v1/pricing-plans/{plan} endpoints so existing Flutter releases keep
 * working without a forced update.
 *
 * Synthetic plan rules:
 *   - There is exactly one plan per active MembershipType
 *   - plan.id == membership_type.id (stable reference)
 *   - amount_npr  = membership_type.default_renewal_charge
 *   - period_months = membership_type.period_months
 *
 * Delete this controller (and its 2 routes) once Flutter drops PricingPlanSummary.
 */
class PricingPlanController extends Controller
{
    public function indexByType(MembershipType $membershipType): JsonResponse
    {
        if (! $membershipType->is_active) {
            return ApiResponse::error('NOT_FOUND', __('Membership type not found.'), [], 404);
        }

        $locale = request()->input('lang', app()->getLocale());
        $includeAll = (bool) request()->boolean('include_all_locales', false);

        $plan = $this->buildSyntheticPlan($membershipType, $locale, $includeAll);

        return ApiResponse::success([
            'items' => [$plan],
        ], [
            'count' => 1,
        ]);
    }

    public function show(int $pricingPlan): JsonResponse
    {
        $type = MembershipType::find($pricingPlan);

        if (! $type || ! $type->is_active) {
            return ApiResponse::error('NOT_FOUND', __('Pricing plan not found.'), [], 404);
        }

        $locale = request()->input('lang', app()->getLocale());
        $includeAll = (bool) request()->boolean('include_all_locales', false);

        return ApiResponse::success([
            'pricing_plan' => $this->buildSyntheticPlan($type, $locale, $includeAll),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSyntheticPlan(MembershipType $type, string $locale, bool $includeAll): array
    {
        $localized = $locale === 'ne' && $type->name_ne ? $type->name_ne : $type->name_en;

        $payload = [
            'id' => $type->id,
            'membership_type_id' => $type->id,
            'name' => $localized,
            'amount_npr' => (float) ($type->default_renewal_charge ?? 0),
            'registration_fee' => $type->registrationFee(),
            'renewal_fee' => (float) ($type->default_renewal_charge ?? 0),
            'period_months' => (int) ($type->period_months ?? 12),
            'is_active' => (bool) $type->is_active,
            'order_index' => (int) ($type->order_index ?? 0),
            'notes' => null,
        ];

        if ($includeAll) {
            $payload['name_en'] = $type->name_en;
            $payload['name_ne'] = $type->name_ne;
            $payload['notes_en'] = null;
            $payload['notes_ne'] = null;
        }

        return $payload;
    }
}
