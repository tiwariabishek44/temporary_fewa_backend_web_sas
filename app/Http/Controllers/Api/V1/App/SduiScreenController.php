<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Middleware\RequireAppVersion;
use App\Models\SduiLayout;
use App\Services\Mobile\HomeFeedService;
use App\Services\Sdui\SduiComposer;
use App\Services\Sdui\SduiLayoutResolver;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SduiScreenController
{
    public function __construct(
        private readonly HomeFeedService $homeFeed,
        private readonly SduiComposer $composer,
        private readonly SduiLayoutResolver $resolver,
    ) {}

    public function __invoke(Request $request, string $screen): JsonResponse
    {
        if ($screen !== 'home') {
            return ApiResponse::error('sdui_screen_unsupported', "Screen [{$screen}] is not composable yet.", [], 404);
        }

        // The layout is resolved from the tenant, never from the request. The
        // `?layout=` parameter this used to honour let any caller read any
        // tenant's layout — no ownership check anywhere.
        $layoutKey = $this->resolver->resolveKey(tenant());

        if ($layoutKey === null) {
            return ApiResponse::error(
                'sdui_layout_unassigned',
                'This tenant has no SDUI layout assigned.',
                [],
                409,
            );
        }

        $layout = SduiLayout::with('sections')->where('key', $layoutKey)->first();

        if ($layout === null) {
            return ApiResponse::error('sdui_layout_not_found', "Layout [{$layoutKey}] not found.", [], 404);
        }

        $locale = (string) ($request->query('lang') ?? app()->getLocale());
        $feed = $this->homeFeed->build($locale, $request->user('sanctum'));

        // Guaranteed present and parseable by RequireAppVersion. Never re-read the
        // header here: a permissive default is how the gate silently failed open.
        $appVersion = (string) $request->attributes->get(RequireAppVersion::ATTRIBUTE);

        $screenPayload = $this->composer->composeHome(
            $layout,
            $feed['data'],
            $feed['meta']['modules_enabled'] ?? [],
            $appVersion,
        );

        return ApiResponse::success($screenPayload, ['layout' => $layoutKey, 'locale' => $locale]);
    }
}
