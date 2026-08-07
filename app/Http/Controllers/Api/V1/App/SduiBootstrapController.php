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

/**
 * One call, immediately after login. `docs/manifest/fixture/bootstrap.json` is
 * the contract — read that file, not this docblock.
 *
 * Returns `{org, update, nav, home}`. The app has no concept of a layout: it
 * receives two ordered lists of **keywords** and renders them against its own
 * compile-time catalog. Labels and icons are app-owned and localised; sending
 * them here would put English chrome in a Nepali app.
 *
 * `update` lives at the top level, never nested inside `home`. An old app whose
 * home fetch fails is exactly the app that most needs the update prompt — hang
 * it off a screen payload and it can never fire when it matters.
 *
 * The nav is filtered by app version and enabled modules, then the floor is
 * re-checked on what we actually serve. A floor that cannot be met is not a
 * screen to degrade further; it is a hard update.
 */
class SduiBootstrapController
{
    public function __construct(
        private readonly HomeFeedService $homeFeed,
        private readonly SduiComposer $composer,
        private readonly SduiLayoutResolver $resolver,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $tenant = tenant();

        $layoutKey = $this->resolver->resolveKey($tenant);

        if ($layoutKey === null) {
            return ApiResponse::error(
                'sdui_layout_unassigned',
                'This tenant has no SDUI layout assigned.',
                [],
                409,
            );
        }

        $layout = SduiLayout::with(['sections', 'navItems'])->where('key', $layoutKey)->first();

        if ($layout === null) {
            return ApiResponse::error('sdui_layout_not_found', "Layout [{$layoutKey}] not found.", [], 404);
        }

        // Guaranteed present and parseable by RequireAppVersion.
        $appVersion = (string) $request->attributes->get(RequireAppVersion::ATTRIBUTE);
        $locale = (string) ($request->query('lang') ?? app()->getLocale());

        $feed = $this->homeFeed->build($locale, $request->user('sanctum'));
        $modulesEnabled = $feed['meta']['modules_enabled'] ?? [];

        $nav = $this->composer->composeNav($layout, $modulesEnabled, $appVersion);
        $home = $this->composer->composeHome($layout, $feed['data'], $modulesEnabled, $appVersion);

        return ApiResponse::success(
            [
                'org' => $this->org($tenant),
                'update' => $this->composer->updateVerdict($nav['tabs'], config('sdui.store_url')),
                'nav' => $nav,
                // `layout` and `update` are stripped: neither belongs on the wire
                // inside a screen payload. See the fixture.
                'home' => [
                    'screen' => $home['screen'],
                    'version' => $home['version'],
                    'sections' => $home['sections'],
                ],
            ],
            ['locale' => $locale],
        );
    }

    /** @return array<string, mixed>|null */
    private function org(mixed $tenant): ?array
    {
        if ($tenant === null) {
            return null;
        }

        $branding = $tenant->getBranding();

        return [
            'id' => $tenant->getKey(),
            'slug' => $tenant->slug,
            'display_name' => $branding['app_name'],
            'logo_url' => $branding['logo_url'],
            'brand_color' => $branding['primary_color'],
        ];
    }
}
