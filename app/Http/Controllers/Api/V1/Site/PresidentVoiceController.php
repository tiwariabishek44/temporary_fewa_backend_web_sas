<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Api\V1\Site\Concerns\StaticPageHelpers;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use App\Support\Content\HomePageRepository;
use Illuminate\Http\JsonResponse;

class PresidentVoiceController extends Controller
{
    use StaticPageHelpers;

    public function __invoke(): JsonResponse
    {
        $locale = $this->resolveLocale();
        $payload = HomePageRepository::presidentForApi($locale);

        if (! $payload) {
            return ApiResponse::error('NOT_FOUND', __('Content not available.'), [], 404);
        }

        return ApiResponse::success($payload, [
            'page' => 'home',
            'section' => 'president',
        ]);
    }
}

