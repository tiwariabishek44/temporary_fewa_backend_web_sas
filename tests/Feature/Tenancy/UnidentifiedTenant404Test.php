<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression: an unknown/deleted-tenant domain (wildcard DNS delivers it to the app)
 * must return a clean 404 with a minimal standalone page — NOT a recursive 500 that
 * crashes trying to query tenant tables on the central connection.
 *
 * Root cause: stancl throws TenantCouldNotBeIdentifiedException for any host that
 * cannot be matched to a tenant row. Laravel's handler used to fall through to
 * errors/500.blade.php which @extends('layouts.public') and queries tenant tables
 * (e.g. associate_types) on the central connection, where they do not exist → 500.
 *
 * Fix: bootstrap/app.php catches TenantCouldNotBeIdentifiedException and renders
 * errors/tenant-not-found.blade.php — a fully standalone minimal page, no @extends.
 */
class UnidentifiedTenant404Test extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    /**
     * A subdomain of a central domain that has NO matching tenant row.
     * In phpunit.xml: TENANCY_CENTRAL_DOMAINS is unset → defaults to localhost,127.0.0.1
     * so `no-such-tenant-xyz.localhost` is a valid subdomain path that hits the resolver
     * and produces TenantCouldNotBeIdentifiedOnDomainException.
     */
    private function unknownTenantUrl(string $path = '/'): string
    {
        return 'http://no-such-tenant-xyz.localhost'.$path;
    }

    public function test_unknown_subdomain_returns_404_not_500(): void
    {
        $response = $this->get($this->unknownTenantUrl('/'));

        $response->assertStatus(404);
    }

    public function test_unknown_subdomain_renders_minimal_tenant_not_found_page(): void
    {
        $response = $this->get($this->unknownTenantUrl('/'));

        $response->assertStatus(404);
        // The minimal standalone page must contain the "Organization not found" marker.
        $response->assertSee('Organization not found');
        // And must NOT contain the x-public.navigation component output or
        // other markers that are only present in the public layout.
        // We confirm it is NOT extending layouts.public by checking the
        // absence of the associates-block / navigation markers.
        $response->assertDontSee('fewaoms-public-nav', false);
    }

    public function test_unknown_subdomain_does_not_extend_public_layout(): void
    {
        // The minimal page is a fully standalone HTML document.
        // Verify it contains required standalone HTML and not the public-layout body.
        $response = $this->get($this->unknownTenantUrl('/'));

        $response->assertStatus(404);

        $content = $response->getContent();

        // Must be a proper HTML document.
        $this->assertStringContainsString('<!DOCTYPE html>', $content);
        // Must have our minimal page marker.
        $this->assertStringContainsString('Organization not found', $content);
        // Must NOT contain the org name Settings::get() call output string that only
        // appears when layouts.public is rendered (which would query tenant tables).
        // We check for x-public component markers that public layout includes.
        $this->assertStringNotContainsString('x-public', $content);
    }

    public function test_unknown_subdomain_json_request_returns_json_404(): void
    {
        // A JSON-expecting request (Accept: application/json) to the root of an
        // unidentifiable tenant domain hits the web middleware group where
        // InitializeTenancyForWebRequests runs → TenantCouldNotBeIdentifiedException
        // → our handler returns ApiResponse::error('TENANT_NOT_FOUND', ..., 404).
        $response = $this->getJson($this->unknownTenantUrl('/'));

        $response->assertStatus(404);
        $response->assertJson([
            'error' => [
                'code' => 'TENANT_NOT_FOUND',
            ],
        ]);
    }

    /**
     * Prove the view itself renders standalone without tenant context.
     * This is the fallback verification that the template is correctly
     * authored (no @extends, no tenant DB queries).
     */
    public function test_tenant_not_found_view_renders_standalone(): void
    {
        $html = view('errors.tenant-not-found')->render();

        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('Organization not found', $html);
        // Blade @extends would produce output from layouts.public which calls Settings::get()
        // which would query tenant tables. If we get here without an exception the view is safe.
    }
}
