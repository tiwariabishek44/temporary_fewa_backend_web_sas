<?php

namespace App\Http\Controllers\Api\V1\Central;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class OrgLookupController extends Controller
{
    public function __invoke(string $slug): JsonResponse
    {
        $tenant = Tenant::where('slug', $slug)
            ->where('status', 'active')
            ->first();

        if (! $tenant) {
            return ApiResponse::error(
                'ORG_NOT_FOUND',
                'Organization not found or inactive.',
                [],
                404
            );
        }

        $primaryDomain = $tenant->domains()->where('is_primary', true)->first();
        $baseDomain = config('app.domain', 'oms.saas');

        // The domains table stores just the subdomain for subdomain-based
        // tenants. Build the full domain for the API response.
        $fullDomain = $primaryDomain
            ? $primaryDomain->domain . '.' . $baseDomain
            : $tenant->slug . '.' . $baseDomain;

        return ApiResponse::success([
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'domain' => $fullDomain,
            'status' => $tenant->status,
            'branding' => $tenant->getBranding(),
        ]);
    }
}
