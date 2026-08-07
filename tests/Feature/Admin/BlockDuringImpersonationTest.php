<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\BlockDuringImpersonation;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Tests\TestCase;

class BlockDuringImpersonationTest extends TestCase
{
    public function test_passthrough_when_session_has_no_impersonation_flag(): void
    {
        $middleware = new BlockDuringImpersonation();
        $request = Request::create('/admin/password', 'PATCH');
        $request->setLaravelSession($this->makeSession([]));

        $called = false;
        $next = function (Request $req) use (&$called) {
            $called = true;
            return response('ok', 200);
        };

        $response = $middleware->handle($request, $next);

        $this->assertTrue($called, 'next() must be called when no impersonation flag is set');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('ok', $response->getContent());
    }

    public function test_blocks_with_403_when_session_has_impersonation_flag(): void
    {
        $middleware = new BlockDuringImpersonation();
        $request = Request::create('/admin/password', 'PATCH');
        $request->setLaravelSession($this->makeSession([
            'impersonation' => [
                'log_id' => 1,
                'superadmin_id' => 1,
                'tenant_id' => 'org1',
                'started_at' => now()->toIso8601String(),
            ],
        ]));

        $called = false;
        $next = function (Request $req) use (&$called) {
            $called = true;
            return response('ok', 200);
        };

        $response = $middleware->handle($request, $next);

        $this->assertFalse($called, 'next() must NOT be called when impersonation flag is set');
        $this->assertSame(403, $response->getStatusCode());

        $payload = json_decode($response->getContent(), true);
        $this->assertSame(false, $payload['success']);
        $this->assertSame('IMPERSONATION_FORBIDDEN', $payload['errors'][0]['code']);
        $this->assertNotEmpty($payload['errors'][0]['message']);
    }

    public function test_blocks_even_when_impersonation_payload_is_minimal(): void
    {
        $middleware = new BlockDuringImpersonation();
        $request = Request::create('/admin/password', 'PATCH');
        $request->setLaravelSession($this->makeSession([
            'impersonation' => [],
        ]));

        $called = false;
        $next = function () use (&$called) {
            $called = true;
            return response('ok', 200);
        };

        $response = $middleware->handle($request, $next);

        $this->assertFalse($called);
        $this->assertSame(403, $response->getStatusCode());
    }

    private function makeSession(array $data): Store
    {
        $store = new Store('test-session', new ArraySessionHandler(60));
        foreach ($data as $key => $value) {
            $store->put($key, $value);
        }
        return $store;
    }
}
