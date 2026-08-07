<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Middleware\RequireAppVersion;
use App\Models\SduiLayout;
use App\Services\Sdui\SduiComposer;
use App\Services\Sdui\SduiLayoutResolver;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SduiNavController
{
    public function __construct(
        private readonly SduiComposer $composer,
        private readonly SduiLayoutResolver $resolver,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        // Resolved from the tenant, never from `?layout=`. See SduiScreenController.
        $layoutKey = $this->resolver->resolveKey(tenant());

        if ($layoutKey === null) {
            return ApiResponse::error(
                'sdui_layout_unassigned',
                'This tenant has no SDUI layout assigned.',
                [],
                409,
            );
        }

        $layout = SduiLayout::with('navItems')->where('key', $layoutKey)->first();

        if ($layout === null) {
            return ApiResponse::error('sdui_layout_not_found', "Layout [{$layoutKey}] not found.", [], 404);
        }

        $appVersion = (string) $request->attributes->get(RequireAppVersion::ATTRIBUTE);

        // In tenant context, gate tabs by module enablement; in no-tenant
        // (central/testing) context pass an empty map so all tabs render.
        $modulesEnabled = tenant() !== null ? Settings::enabledModules() : [];
        $nav = $this->composer->composeNav($layout, $modulesEnabled, $appVersion);

        return ApiResponse::success($nav, ['layout' => $layoutKey]);
    }
}
