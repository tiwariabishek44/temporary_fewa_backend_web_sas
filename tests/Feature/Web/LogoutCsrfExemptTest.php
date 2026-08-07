<?php

namespace Tests\Feature\Web;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * BUG 3 — /logout → 419 Page Expired.
 *
 * POST /logout (route 'logout'), /admin/logout ('admin.logout') and
 * /superadmin/logout ('superadmin.logout') returned 419 when the CSRF session
 * token was stale (long-open / cached / restored tab). Logging out is
 * idempotent and not a sensitive state-changing operation — the worst a forged
 * request can do is sign the victim out — so the logout routes are exempted
 * from CSRF validation, mirroring the existing /locale exemption.
 *
 * The testing environment short-circuits tokensMatch(), so a plain post()
 * cannot prove the 419 is gone. We assert the exemption is registered with the
 * ValidateCsrfToken middleware via its public getExcludedPaths() API; this
 * fails if the bootstrap/app.php exemption line is removed.
 */
class LogoutCsrfExemptTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_routes_are_exempt_from_csrf_validation(): void
    {
        $excludedPaths = $this->app->make(ValidateCsrfToken::class)->getExcludedPaths();

        foreach (['logout', 'admin/logout', 'superadmin/logout'] as $path) {
            $this->assertContains(
                $path,
                $excludedPaths,
                "POST /{$path} must be exempt from CSRF validation so a stale session token does not 419 the logout."
            );
        }
    }

    public function test_csrf_exemptions_remain_exact_paths_only(): void
    {
        $excludedPaths = $this->app->make(ValidateCsrfToken::class)->getExcludedPaths();

        // Exemptions must stay exact-path matches — never wildcard patterns that
        // could accidentally disable CSRF on broader, sensitive routes.
        $this->assertEmpty(
            array_filter($excludedPaths, fn (string $path): bool => str_contains($path, '*')),
            'CSRF exemptions must be exact paths, not wildcard patterns.'
        );

        // The login routes must NEVER be exempt (those are sensitive).
        $this->assertNotContains('login', $excludedPaths);
        $this->assertNotContains('admin/login', $excludedPaths);
    }
}
