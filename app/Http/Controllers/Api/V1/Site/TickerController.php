<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Services\PublicSite\TickerService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TickerController extends Controller
{
    public function __construct(private readonly TickerService $ticker) {}

    public function __invoke(Request $request): JsonResponse
    {
        // Honour ?lang= query parameter, falling back to the app locale.
        $locale = $request->query('lang', app()->getLocale());
        if (in_array($locale, ['en', 'ne'], true)) {
            app()->setLocale($locale);
        }

        $items = $this->ticker->items(10)->values()->all();

        return ApiResponse::success(['items' => $items]);
    }
}
