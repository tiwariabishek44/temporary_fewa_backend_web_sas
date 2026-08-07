<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Api\V1\Site\Concerns\StaticPageHelpers;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use App\Support\Content\StaticPageRepository;
use Illuminate\Http\JsonResponse;

class PrivacyPolicyController extends Controller
{
    use StaticPageHelpers;

    public function __invoke(): JsonResponse
    {
        $locale = $this->resolveLocale();

        $data = StaticPageRepository::privacy($locale);

        if (! $data) {
            return ApiResponse::error('NOT_FOUND', __('Content not available.'), [], 404);
        }

        return ApiResponse::success($data, ['page' => 'privacy']);
    }
}
