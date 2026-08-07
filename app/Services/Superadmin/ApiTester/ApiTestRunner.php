<?php

namespace App\Services\Superadmin\ApiTester;

use App\Models\ApiEndpoint;
use App\Models\ApiEndpointRun;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\TenantTestCredential;
use App\Support\ApiTester\HeaderRedactor;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ApiTestRunner
{
    public const FIFO_KEEP = 50;

    /**
     * @param  array<string, scalar>  $pathParams
     * @param  array<string, scalar>  $queryParams
     * @param  array<string, string>  $headers
     */
    public function run(
        ApiEndpoint $endpoint,
        array $pathParams,
        array $queryParams,
        array $headers,
        string|array|null $body,
        string $runAs,
        ?string $customToken,
        bool $dryRun,
        SuperadminUser $actor,
        ?string $targetDomain = null,
    ): ApiTestResult {
        $domain = $targetDomain
            ?? config('platform.api_tester.target_tenant_domain', 'test.fewaoms.com');

        $uri = $this->substitutePathParams($endpoint->uri, $pathParams);
        $url = "https://{$domain}/{$uri}";

        $token = match (true) {
            $runAs === 'anonymous' => null,
            $runAs === 'custom' => $customToken,
            default => $this->resolveTokenFor($runAs, $domain),
        };

        $runId = (string) Str::uuid();
        $sig = hash_hmac('sha256', $runId, (string) config('app.key'));

        $defaultHeaders = [
            'Accept' => 'application/json',
            'X-Tester-Run-Id' => $runId,
            'X-Tester-Signature' => $sig,
        ];
        if ($dryRun) {
            $defaultHeaders['X-Tester-Dry-Run'] = '1';
        }

        $effectiveHeaders = array_merge($defaultHeaders, $headers);
        if ($token) {
            $effectiveHeaders['Authorization'] = 'Bearer '.$token;
        }
        if ($queryParams) {
            $url .= '?'.http_build_query($queryParams);
        }

        $start = microtime(true);
        try {
            $method = strtolower($endpoint->method);
            $client = Http::withHeaders($effectiveHeaders)->timeout(30);

            // Don't pass `$body ?? []` for body-less methods: Laravel's HTTP
            // client forwards the empty array to Guzzle's `query` option,
            // which then *replaces* any query string already in $url. That
            // silently strips ?foo=bar and yields a false 422.
            $response = $body !== null
                ? $client->{$method}($url, $body)
                : $client->{$method}($url);
            $duration = (int) round((microtime(true) - $start) * 1000);
            $status = $response->status();
            $respHeaders = $this->normalizeResponseHeaders($response);
            $respBody = $response->body();
            $error = null;
        } catch (\Throwable $e) {
            $duration = (int) round((microtime(true) - $start) * 1000);
            $status = 0;
            $respHeaders = [];
            $respBody = '';
            $error = mb_substr($e->getMessage(), 0, 1024);
        }

        $run = ApiEndpointRun::create([
            'api_endpoint_id' => $endpoint->id,
            'ran_by_admin_user_id' => $actor->id,
            'run_as' => $runAs,
            'request_method' => $endpoint->method,
            'request_uri' => $url,
            'request_headers' => HeaderRedactor::redact($effectiveHeaders),
            'request_body' => is_array($body) ? json_encode($body) : $body,
            'dry_run' => $dryRun,
            'response_status' => $status,
            'response_headers' => $respHeaders,
            'response_body' => $respBody,
            'response_size_bytes' => strlen((string) $respBody),
            'duration_ms' => $duration,
            'error_message' => $error,
        ]);

        $this->prune($endpoint);

        return new ApiTestResult(
            run: $run,
            status: $status,
            durationMs: $duration,
            headers: $respHeaders,
            body: $respBody,
            error: $error,
        );
    }

    /**
     * @param  array<string, scalar>  $params
     */
    private function substitutePathParams(string $uri, array $params): string
    {
        foreach ($params as $name => $value) {
            $uri = str_replace('{'.$name.'}', rawurlencode((string) $value), $uri);
            $uri = str_replace('{'.$name.'?}', rawurlencode((string) $value), $uri);
        }
        return $uri;
    }

    private function resolveTokenFor(string $runAs, string $domain): ?string
    {
        $tenant = Tenant::whereHas(
            'domains',
            fn ($q) => $q->where('domain', $domain)
        )->first();

        if (! $tenant) {
            return null;
        }

        $cred = TenantTestCredential::where('tenant_id', $tenant->id)
            ->where('label', ucfirst($runAs))
            ->first();

        return $cred?->token_encrypted;
    }

    /**
     * @return array<string, string>
     */
    private function normalizeResponseHeaders(Response $response): array
    {
        return array_map(
            fn ($v) => is_array($v) ? ($v[0] ?? '') : (string) $v,
            $response->headers()
        );
    }

    private function prune(ApiEndpoint $endpoint): void
    {
        $unpinnedIds = ApiEndpointRun::where('api_endpoint_id', $endpoint->id)
            ->where('pinned', false)
            ->orderByDesc('created_at')
            ->skip(self::FIFO_KEEP)
            ->take(PHP_INT_MAX)
            ->pluck('id');

        if ($unpinnedIds->isNotEmpty()) {
            ApiEndpointRun::whereIn('id', $unpinnedIds)->delete();
        }
    }
}
