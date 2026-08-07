<?php

namespace App\Http\Controllers\Api\Platform\V1;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class TenantConfigController extends Controller
{
    public const CACHE_CONTROL = 'public, s-maxage=300, max-age=60';

    public function __invoke(string $slug): JsonResponse
    {
        $tenant = Tenant::query()
            ->where('slug', $slug)
            ->where('status', 'active')
            ->first();

        if ($tenant === null) {
            return ApiResponse::error(
                code: 'TENANT_NOT_FOUND',
                message: 'Unknown tenant slug.',
                status: 404,
            );
        }

        $ui = $tenant->resolvePlatformUiConfig();

        return ApiResponse::success(
            data: [
                'tenant_slug' => $tenant->slug,
                'schema_version' => $ui['schema_version'],
                'ui' => $ui['ui'],
            ],
            headers: [
                'Cache-Control' => self::CACHE_CONTROL,
            ],
        );
    }
}
