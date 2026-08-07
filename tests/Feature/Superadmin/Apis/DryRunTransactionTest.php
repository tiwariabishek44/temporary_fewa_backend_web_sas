<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Http\Middleware\DryRunTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DryRunTransactionTest extends TestCase
{
    public function test_passthrough_when_dry_run_header_absent(): void
    {
        $middleware = new DryRunTransaction();
        $request = Request::create('/api/v1/anything', 'POST');

        $called = false;
        $response = $middleware->handle($request, function () use (&$called) {
            $called = true;
            return new Response('ok', 200);
        });

        $this->assertTrue($called);
        $this->assertNull($response->headers->get('X-Tester-Dry-Run'));
    }

    public function test_passthrough_when_signature_invalid(): void
    {
        $middleware = new DryRunTransaction();
        $request = Request::create('/api/v1/anything', 'POST');
        $request->headers->set('X-Tester-Dry-Run', '1');
        $request->headers->set('X-Tester-Run-Id', 'rid-1');
        $request->headers->set('X-Tester-Signature', 'bogus');

        $response = $middleware->handle($request, fn () => new Response('ok', 201));

        $this->assertSame(201, $response->getStatusCode());
        $this->assertNull(
            $response->headers->get('X-Tester-Dry-Run'),
            'Without a valid signature, the response must NOT be flagged'
        );
    }

    public function test_passthrough_when_method_is_get(): void
    {
        $middleware = new DryRunTransaction();
        $runId = 'rid-1';
        $sig = hash_hmac('sha256', $runId, (string) config('app.key'));

        $request = Request::create('/api/v1/anything', 'GET');
        $request->headers->set('X-Tester-Dry-Run', '1');
        $request->headers->set('X-Tester-Run-Id', $runId);
        $request->headers->set('X-Tester-Signature', $sig);

        $response = $middleware->handle($request, fn () => new Response('ok', 200));

        $this->assertNull(
            $response->headers->get('X-Tester-Dry-Run'),
            'GET should bypass the transaction wrapper'
        );
    }

    public function test_signed_dry_run_post_wraps_in_transaction_and_rolls_back(): void
    {
        $middleware = new DryRunTransaction();
        $runId = 'rid-2';
        $sig = hash_hmac('sha256', $runId, (string) config('app.key'));

        $request = Request::create('/api/v1/echo', 'POST');
        $request->headers->set('X-Tester-Dry-Run', '1');
        $request->headers->set('X-Tester-Run-Id', $runId);
        $request->headers->set('X-Tester-Signature', $sig);

        $beganTx = false;
        $rolledBack = false;
        DB::listen(function ($query) {
            // No-op listener; presence of any DB activity is not required
            // for this assertion-flow test.
        });

        // Spy on the connection by using transactionLevel before/after.
        $beforeLevel = DB::transactionLevel();

        $response = $middleware->handle($request, function () use (&$beganTx) {
            $beganTx = DB::transactionLevel() > 0;
            return new Response('created', 201);
        });

        $afterLevel = DB::transactionLevel();

        $this->assertTrue(
            $beganTx,
            'Inside the closure, a transaction should be open'
        );
        $this->assertSame(
            $beforeLevel,
            $afterLevel,
            'Transaction must be rolled back, restoring the original level'
        );
        $this->assertSame(
            'rolled-back',
            $response->headers->get('X-Tester-Dry-Run'),
            'Response must carry the X-Tester-Dry-Run: rolled-back marker'
        );
        $this->assertSame(201, $response->getStatusCode());
    }

    public function test_exception_inside_closure_still_rolls_back(): void
    {
        $middleware = new DryRunTransaction();
        $runId = 'rid-3';
        $sig = hash_hmac('sha256', $runId, (string) config('app.key'));

        $request = Request::create('/api/v1/explode', 'POST');
        $request->headers->set('X-Tester-Dry-Run', '1');
        $request->headers->set('X-Tester-Run-Id', $runId);
        $request->headers->set('X-Tester-Signature', $sig);

        $beforeLevel = DB::transactionLevel();

        try {
            $middleware->handle($request, function () {
                throw new \RuntimeException('boom');
            });
            $this->fail('Expected RuntimeException to bubble');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertSame(
            $beforeLevel,
            DB::transactionLevel(),
            'On exception, transaction must still be rolled back'
        );
    }
}
