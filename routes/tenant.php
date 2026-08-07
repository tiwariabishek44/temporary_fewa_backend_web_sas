<?php

declare(strict_types=1);

use App\Http\Middleware\IdentifySubOrg;
use App\Http\Middleware\InitializeTenancyByNestedHost;
use App\Http\Middleware\ResolveSubOrgFromHeader;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| These routes are loaded by the TenancyServiceProvider and are wrapped
| in tenancy middleware. All existing web and API routes for tenants
| are included here.
|
*/

// Tenant web routes
//
// Sub-Orgs SP1 Phase D (task D2): InitializeTenancyByNestedHost replaces
// stancl's raw InitializeTenancyByDomainOrSubdomain here. This is one of TWO
// call sites that used to run the leftmost-label matcher directly (the other
// is InitializeTenancyForWebRequests, prepended to the global 'web' group) --
// patching only one would leave a nested sub-org host
// (e.g. uae.sotest.fewaoms.com) mis-resolved to tenant "uae" on whichever
// site was missed. See docs/superpowers/plans/2026-07-06-suborgs-phaseD-
// nested-host.md §2.2/§6 risk 2.
Route::middleware([
    'web',
    InitializeTenancyByNestedHost::class,
    PreventAccessFromCentralDomains::class,
])->group(base_path('routes/tenant-web.php'));

// Tenant API routes
Route::middleware([
    'api',
    InitializeTenancyByNestedHost::class,
    // Sub-Orgs SP1 Phase D (task D3): host-based sub-org resolution, now
    // wired into the tenant-API group too (previously 'web'-only). Runs
    // immediately after tenancy is resolved and BEFORE
    // ResolveSubOrgFromHeader below, so: (a) it never runs SubOrg::find on a
    // central/non-tenant context (tenant()===null guard) or when the
    // suborgs module is off (zero-cost short-circuit, task D4); and (b) the
    // dev/test X-Sub-Org header can still layer its own resolution on top
    // (both middlewares reset SubOrgContext first, then set independently --
    // running IdentifySubOrg first keeps the header the more specific/
    // explicit override for test/dev clients, preserving that regression).
    IdentifySubOrg::class,
    PreventAccessFromCentralDomains::class,
    'dry-run',
    // Sub-Orgs SP1 Phase A (Task 9): dev/test-only X-Sub-Org header
    // resolution. Zero-impact when off/absent -- see the middleware's
    // docblock.
    ResolveSubOrgFromHeader::class,
])->prefix('api')->group(base_path('routes/tenant-api.php'));
