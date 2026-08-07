<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Models\MembershipType;
use App\Services\Membership\CatalogService;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;

class MembershipTypeController extends Controller
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function index(): JsonResponse
    {
        $hasTypes = Settings::membershipHasTypes();

        if (! $hasTypes) {
            return ApiResponse::success([
                'items' => [],
                'has_types' => false,
                'payments_enabled' => Settings::membershipRequiresPayment(),
            ], [
                'count' => 0,
            ]);
        }

        $locale = request()->input('lang', app()->getLocale());
        $includeAll = (bool) request()->boolean('include_all_locales', false);

        $types = $this->catalog->activeTypes()
            ->map(function (MembershipType $type) use ($locale, $includeAll) {
                $payload = $this->catalog->transformType($type, $locale);

                if (! $includeAll) {
                    unset($payload['name_en'], $payload['name_ne'], $payload['description_en'], $payload['description_ne']);
                }

                return $payload;
            })
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => $types,
            'has_types' => true,
            'payments_enabled' => Settings::membershipRequiresPayment(),
        ], [
            'count' => count($types),
        ]);
    }

    public function show(MembershipType $membershipType): JsonResponse
    {
        if (! $membershipType->is_active) {
            return ApiResponse::error('NOT_FOUND', __('Membership type not found.'), [], 404);
        }

        $locale = request()->input('lang', app()->getLocale());
        $includeAll = (bool) request()->boolean('include_all_locales', false);

        $payload = $this->catalog->transformType($membershipType, $locale);

        if (! $includeAll) {
            unset($payload['name_en'], $payload['name_ne'], $payload['description_en'], $payload['description_ne']);
        }

        return ApiResponse::success([
            'membership_type' => $payload,
        ]);
    }
}
