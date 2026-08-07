<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Services\Mobile\HomeFeedService;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HomeFeedController extends Controller
{
    public function __construct(private readonly HomeFeedService $service) {}

    public function __invoke(Request $request): Response|JsonResponse
    {
        $locale = $this->resolveLocale($request);

        $viewer = $request->user('sanctum');

        $feed = $this->service->build($locale, $viewer);

        $etag = $feed['etag'];

        if ($this->matchesClientEtag($request, $etag)) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=60',
            ]);
        }

        return ApiResponse::success(
            $feed['data'],
            $feed['meta'],
            200,
            [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=60',
            ],
        );
    }

    private function resolveLocale(Request $request): string
    {
        $candidate = $request->query('lang')
            ?? $request->header('Accept-Language')
            ?? app()->getLocale();

        $candidate = strtolower(substr((string) $candidate, 0, 2));

        $supported = Settings::supportedLocales();

        return in_array($candidate, $supported, true) ? $candidate : Settings::defaultLocaleApp();
    }

    private function matchesClientEtag(Request $request, string $etag): bool
    {
        $header = $request->headers->get('If-None-Match');

        if (! $header) {
            return false;
        }

        foreach (array_map('trim', explode(',', $header)) as $candidate) {
            if ($candidate === $etag || $candidate === ltrim($etag, 'W/')) {
                return true;
            }
        }

        return false;
    }
}
