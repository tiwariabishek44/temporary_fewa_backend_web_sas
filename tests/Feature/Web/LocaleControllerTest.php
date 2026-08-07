<?php

namespace Tests\Feature\Web;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LocaleControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Regression guard for the public language-switcher 419 dead-end.
     *
     * Anonymous visitors with a stale/expired session POST to /locale and
     * used to get a 419 error page. bootstrap/app.php exempts the route via
     * $middleware->validateCsrfTokens(except: ['locale']).
     *
     * A plain post() cannot prove this — the testing environment
     * short-circuits tokensMatch() — so this asserts the exemption is
     * actually registered with the middleware via its public
     * getExcludedPaths() API. It fails if the bootstrap line is removed.
     */
    public function test_locale_route_is_exempt_from_csrf_validation(): void
    {
        $excludedPaths = $this->app->make(ValidateCsrfToken::class)->getExcludedPaths();

        $this->assertContains(
            'locale',
            $excludedPaths,
            'POST /locale must be exempt from CSRF validation (validateCsrfTokens(except: [\'locale\']) in bootstrap/app.php).'
        );

        // The exemption must stay an exact-path match for /locale only — no
        // other routes and no wildcard patterns.
        $this->assertNotContains(
            'login',
            $excludedPaths,
            'CSRF exemption for /locale must not leak onto other routes.'
        );
        $this->assertEmpty(
            array_filter($excludedPaths, fn (string $path): bool => str_contains($path, '*')),
            'CSRF exemptions must be exact paths, not wildcard patterns.'
        );
    }

    public function test_locale_store_returns_json_envelope_when_requested(): void
    {
        $response = $this->postJson(route('locale.store'), [
            'locale' => 'en',
        ]);

        $response
            ->assertOk()
            ->assertJson([
                'data' => ['locale' => 'en'],
                'meta' => [],
                'error' => null,
            ])
            ->assertCookie('fewaoms_locale', 'en');
    }

    public function test_locale_store_redirects_back_for_standard_post(): void
    {
        $response = $this->from('/')->post(route('locale.store'), [
            'locale' => 'ne',
        ]);

        $response
            ->assertRedirect('/')
            ->assertCookie('fewaoms_locale', 'ne');
    }
}
