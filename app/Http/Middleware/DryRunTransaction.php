<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class DryRunTransaction
{
    /**
     * If the request carries an HMAC-signed X-Tester-Dry-Run header on a
     * write verb, wrap the downstream handler in a transaction that we
     * forcibly roll back. Stamps the response with X-Tester-Dry-Run:
     * rolled-back so the caller can verify the safety net engaged.
     *
     * Without a valid signature, the header is ignored and the request is
     * processed normally. This prevents an attacker who learned the header
     * names from triggering side-effect-free writes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->header('X-Tester-Dry-Run') !== '1') {
            return $next($request);
        }

        if (! $this->signatureValid($request)) {
            return $next($request);
        }

        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $connection = DB::connection();
        $connection->beginTransaction();

        try {
            /** @var Response $response */
            $response = $next($request);
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        $connection->rollBack();
        $response->headers->set('X-Tester-Dry-Run', 'rolled-back');

        return $response;
    }

    private function signatureValid(Request $request): bool
    {
        $runId = $request->header('X-Tester-Run-Id');
        $sig = $request->header('X-Tester-Signature');
        if (! $runId || ! $sig) {
            return false;
        }
        $expected = hash_hmac('sha256', (string) $runId, (string) config('app.key'));
        return hash_equals($expected, (string) $sig);
    }
}
