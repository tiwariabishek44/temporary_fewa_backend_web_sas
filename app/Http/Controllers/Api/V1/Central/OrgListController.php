<?php

namespace App\Http\Controllers\Api\V1\Central;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class OrgListController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $baseDomain = config('app.domain', 'oms.saas');

        $tenants = Tenant::where('status', 'active')
            ->with(['domains' => fn ($query) => $query->where('is_primary', true)])
            ->orderBy('name')
            ->get();

        $orgs = $tenants->map(function (Tenant $tenant) use ($baseDomain): array {
            $primaryDomain = $tenant->domains->first();

            $fullDomain = $primaryDomain
                ? $primaryDomain->domain.'.'.$baseDomain
                : $tenant->slug.'.'.$baseDomain;

            return [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'domain' => $fullDomain,
                'status' => $tenant->status,
                'branding' => $tenant->getBranding(),
            ];
        })->values()->all();

        return ApiResponse::success($orgs, ['count' => count($orgs)]);
    }
}
