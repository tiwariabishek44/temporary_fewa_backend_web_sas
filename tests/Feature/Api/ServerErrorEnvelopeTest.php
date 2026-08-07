<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\TestCase;

/**
 * Generic 500 leak / envelope (audit fix #1).
 *
 * An UNHANDLED throwable on an `api/*` route must return the standard
 * { data, meta, error } envelope with HTTP 500 and error.code SERVER_ERROR —
 * NOT Laravel's default renderer, which leaks the exception message + stack
 * trace (and any SQL) when APP_DEBUG is on. No DB is touched: the route is a
 * stub that throws immediately.
 */
class ServerErrorEnvelopeTest extends TestCase
{
    private const SENSITIVE = 'SECRET: SQLSTATE select * from admin_users';

    protected function setUp(): void
    {
        parent::setUp();

        // A bare stub route (no tenancy/DB middleware) that throws an unhandled
        // exception, so only the FINAL \Throwable catch-all can produce a response.
        Route::get('/api/v1/__test_server_error', function (): void {
            throw new \RuntimeException(self::SENSITIVE);
        });

        // Status-carrying exceptions on api/* — used to prove the catch-all does
        // NOT rewrite a real 4xx to a blanket 500 for non-JSON callers.
        Route::get('/api/v1/__test_not_found', function (): void {
            throw new NotFoundHttpException('missing');
        });
        Route::get('/api/v1/__test_rate_limited', function (): void {
            throw new TooManyRequestsHttpException(30, 'slow down');
        });
    }

    public function test_unhandled_exception_returns_generic_500_envelope_without_leaking_in_production(): void
    {
        // Simulate production: APP_DEBUG off — no detail may ever leak.
        config(['app.debug' => false]);

        $response = $this->getJson('/api/v1/__test_server_error');

        $response->assertStatus(500)
            ->assertJsonStructure([
                'data',
                'meta',
                'error' => ['code', 'message', 'details'],
            ])
            ->assertJsonPath('data', null)
            ->assertJsonPath('error.code', 'SERVER_ERROR');

        // The envelope must not carry the exception message, class, or trace.
        $body = $response->getContent();
        $this->assertStringNotContainsString(self::SENSITIVE, $body);
        $this->assertStringNotContainsString('RuntimeException', $body);
        $this->assertSame([], $response->json('error.details'));
    }

    public function test_debug_mode_includes_detail_but_still_uses_the_envelope(): void
    {
        // Local/dev: APP_DEBUG on — detail is allowed to aid diagnosis, but the
        // response is STILL the envelope (never the default HTML/JSON error page).
        config(['app.debug' => true]);

        $response = $this->getJson('/api/v1/__test_server_error');

        $response->assertStatus(500)
            ->assertJsonPath('error.code', 'SERVER_ERROR')
            ->assertJsonPath('data', null);

        $details = $response->json('error.details');
        $this->assertSame(\RuntimeException::class, $details['exception']);
        $this->assertSame(self::SENSITIVE, $details['message']);
    }

    public function test_non_json_api_404_keeps_its_status_and_is_not_rewritten_to_500(): void
    {
        config(['app.debug' => false]);

        // Non-JSON Accept: the named handlers return null for these, so without the
        // type guard the catch-all would flatten this 404 to a 500.
        $response = $this->get('/api/v1/__test_not_found', ['Accept' => 'text/html']);

        $this->assertSame(404, $response->getStatusCode());
        // Must NOT be the generic server-error envelope.
        $this->assertStringNotContainsString('SERVER_ERROR', (string) $response->getContent());
    }

    public function test_non_json_api_429_keeps_status_and_retry_after_header(): void
    {
        config(['app.debug' => false]);

        $response = $this->get('/api/v1/__test_rate_limited', ['Accept' => 'text/html']);

        $this->assertSame(429, $response->getStatusCode());
        // Retry-After must survive — rate-limit backoff depends on it. The
        // catch-all would have discarded it.
        $this->assertSame('30', $response->headers->get('Retry-After'));
        $this->assertStringNotContainsString('SERVER_ERROR', (string) $response->getContent());
    }
}
