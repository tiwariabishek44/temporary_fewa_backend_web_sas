<?php

namespace App\Http\Controllers\Api\V1\MemberTypes;

use App\Http\Controllers\Controller;
use App\Services\Membership\MembershipApplicationService;
use App\Services\MemberTypes\MemberTypePublicService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemberTypeController extends Controller
{
    public function __construct(
        private readonly MemberTypePublicService $service,
        private readonly MembershipApplicationService $applicationService,
    ) {}

    /**
     * GET /api/v1/member-types — public, ordered member-type list.
     */
    public function index(Request $request): JsonResponse
    {
        $locale = $this->locale($request);

        $items = $this->service->publicTypes($locale);

        return ApiResponse::success(
            ['items' => $items],
            ['count' => count($items)],
        );
    }

    /**
     * GET /api/v1/member-types/home — ordered curated, public member-type
     * sections each with their published entries nested (board → founding →
     * others). One call for the mobile home member feed.
     */
    public function home(Request $request): JsonResponse
    {
        $locale = $this->locale($request);

        $items = $this->service->homeSections($locale);

        return ApiResponse::success(
            ['items' => $items],
            ['count' => count($items)],
        );
    }

    /**
     * GET /api/v1/member-types/{slug}/entries — published curated entries.
     */
    public function entries(Request $request, string $slug): JsonResponse
    {
        $locale = $this->locale($request);

        if (! $this->service->findPublicCuratedType($slug)) {
            return ApiResponse::error('NOT_FOUND', __('Member type not found.'), [], 404);
        }

        $items = $this->service->entriesFor($slug, $locale);

        return ApiResponse::success(
            ['items' => $items],
            ['count' => count($items)],
        );
    }

    /**
     * GET /api/v1/member-types/{slug}/registration-schema — delegates to the
     * membership application schema (fields / document_requirements / settings).
     */
    public function registrationSchema(Request $request, string $slug): JsonResponse
    {
        $type = $this->service->findPublicRegistrationType($slug);

        if (! $type) {
            return ApiResponse::error('NOT_FOUND', __('Member type not found.'), [], 404);
        }

        $this->locale($request);

        return ApiResponse::success(
            $this->applicationService->getApplicationSchema($type->membership_type_id),
        );
    }

    private function locale(Request $request): string
    {
        $locale = $request->string('lang', app()->getLocale())->value();
        app()->setLocale($locale);

        return $locale;
    }
}
