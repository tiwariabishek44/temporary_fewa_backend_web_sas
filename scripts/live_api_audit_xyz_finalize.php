<?php

use App\Models\ApiEndpoint;
use App\Models\ApiEndpointRun;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\TenantTestCredential;
use App\Support\ApiTester\HeaderRedactor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

$domain = 'xyz.fewaoms.com';
$baseUrl = "https://{$domain}";
$testedAt = now()->toIso8601String();
$reportPath = '/tmp/xyz-api-live-audit-2026-05-12.md';
$password = 'ApiTest#2026!';

$actor = SuperadminUser::query()->firstOrFail();
$tenant = Tenant::query()->findOrFail('xyz');

echo "Running targeted final checks for {$baseUrl}\n";

tenancy()->initialize($tenant);
$memberToken = TenantTestCredential::on('central')
    ->where('tenant_id', $tenant->id)
    ->where('label', 'Member')
    ->value('token_encrypted');

$registered = App\Models\User::query()->where('email', 'api-registered-xyz@fewaoms.com')->firstOrFail();
$invoice = App\Models\Invoice::query()->where('reference_no', 'XYZ-API-INV-001')->firstOrFail();
$payment = App\Models\Payment::query()->where('txn_ref', 'XYZ-API-PAY-001')->firstOrFail();
Cache::put('otp:code:forgot_password:'.Str::lower($registered->email), [
    'hash' => Hash::make('123456'),
    'expires_at' => now()->addMinutes(5),
], 300);
tenancy()->end();

$targets = [
    [
        'endpoint' => endpoint('POST', 'api/v1/auth/password/reset'),
        'auth_type' => 'public',
        'method' => 'POST',
        'url' => "{$baseUrl}/api/v1/auth/password/reset",
        'headers' => ['Accept' => 'application/json'],
        'body' => [
            'email' => $registered->email,
            'code' => '123456',
            'password' => $password,
            'password_confirmation' => $password,
        ],
    ],
    [
        'endpoint' => endpoint('POST', 'api/v1/auth/register'),
        'auth_type' => 'public',
        'method' => 'POST',
        'url' => "{$baseUrl}/api/v1/auth/register",
        'headers' => ['Accept' => 'application/json'],
        'body' => [
            'name' => 'XYZ API Final Register '.Str::random(5),
            'email' => 'api-final-register-'.Str::lower(Str::random(8)).'@fewaoms.com',
            'password' => $password,
        ],
    ],
];

$invoiceArtifact = json_decode(curlRequest('GET', "{$baseUrl}/api/v1/invoices/{$invoice->id}/download", [
    'Accept' => 'application/json',
    'Authorization' => 'Bearer '.$memberToken,
], null)['body'], true);
$invoiceUrl = data_get($invoiceArtifact, 'data.download.download_url');
if ($invoiceUrl) {
    $targets[] = [
        'endpoint' => endpoint('GET', 'api/v1/invoices/{invoice}/pdf'),
        'auth_type' => 'public',
        'method' => 'GET',
        'url' => $invoiceUrl,
        'headers' => ['Accept' => 'application/json'],
        'body' => null,
    ];
}

$receiptArtifact = json_decode(curlRequest('GET', "{$baseUrl}/api/v1/payments/{$payment->id}/receipt", [
    'Accept' => 'application/json',
    'Authorization' => 'Bearer '.$memberToken,
], null)['body'], true);
$receiptUrl = data_get($receiptArtifact, 'data.receipt.download.download_url');
if ($receiptUrl) {
    $targets[] = [
        'endpoint' => endpoint('GET', 'api/v1/payments/{payment}/receipt/download'),
        'auth_type' => 'public',
        'method' => 'GET',
        'url' => $receiptUrl,
        'headers' => ['Accept' => 'application/json'],
        'body' => null,
    ];
}

foreach ($targets as $index => $target) {
    if ($index === 0) {
        sleep(65);
    }

    $runId = (string) Str::uuid();
    $headers = $target['headers'] + [
        'X-Tester-Run-Id' => $runId,
        'X-Tester-Signature' => hash_hmac('sha256', $runId, (string) config('app.key')),
    ];

    $started = microtime(true);
    $response = curlRequest($target['method'], $target['url'], $headers, $target['body']);
    $durationMs = (int) round((microtime(true) - $started) * 1000);

    ApiEndpointRun::query()->create([
        'api_endpoint_id' => $target['endpoint']->id,
        'ran_by_admin_user_id' => $actor->id,
        'run_as' => $target['auth_type'] === 'public' ? 'anonymous' : 'member',
        'request_method' => $target['method'],
        'request_uri' => $target['url'],
        'request_headers' => HeaderRedactor::redact($headers),
        'request_body' => $target['body'] !== null ? json_encode($target['body']) : null,
        'dry_run' => false,
        'response_status' => $response['status'],
        'response_headers' => $response['headers'],
        'response_body' => $response['body'],
        'response_size_bytes' => strlen((string) $response['body']),
        'duration_ms' => $durationMs,
        'error_message' => null,
    ]);

    $passed = $response['status'] >= 200 && $response['status'] < 300;
    if ($passed) {
        updateEndpointDescription($target['endpoint'], $domain, $testedAt, $response['body']);
    }

    printf("%s %s => %s %s\n", $target['method'], $target['endpoint']->uri, $response['status'], $passed ? 'PASS' : 'FAIL');
}

rewriteReport($reportPath, $domain, $testedAt);
echo "Final report rewritten at {$reportPath}\n";

function endpoint(string $method, string $uri): ApiEndpoint
{
    return ApiEndpoint::query()
        ->where('method', $method)
        ->where('uri', $uri)
        ->firstOrFail();
}

function curlRequest(string $method, string $url, array $headers, ?array $body): array
{
    $tmpBase = tempnam(sys_get_temp_dir(), 'api-final-');
    $headerFile = $tmpBase.'.headers';
    $bodyFile = $tmpBase.'.body';
    $requestFile = $tmpBase.'.request';

    $args = ['curl', '-sS', '-k', '-X', $method, '-D', $headerFile, '-o', $bodyFile, '-w', '%{http_code}'];
    foreach ($headers as $key => $value) {
        $args[] = '-H';
        $args[] = "{$key}: {$value}";
    }
    if ($body !== null) {
        file_put_contents($requestFile, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $args[] = '-H';
        $args[] = 'Content-Type: application/json';
        $args[] = '--data-binary';
        $args[] = '@'.$requestFile;
    }
    $args[] = $url;

    $process = new Process($args);
    $process->setTimeout(45);
    $process->run();

    $status = (int) trim($process->getOutput());
    $rawHeaders = is_file($headerFile) ? (string) file_get_contents($headerFile) : '';
    $respBody = is_file($bodyFile) ? (string) file_get_contents($bodyFile) : '';

    @unlink($headerFile);
    @unlink($bodyFile);
    @unlink($requestFile);
    @unlink($tmpBase);

    return [
        'status' => $status,
        'headers' => parseCurlHeaders($rawHeaders),
        'body' => $respBody,
    ];
}

function parseCurlHeaders(string $rawHeaders): array
{
    $blocks = preg_split("/\r?\n\r?\n/", trim($rawHeaders)) ?: [];
    $last = trim((string) end($blocks));
    $headers = [];

    foreach (preg_split("/\r?\n/", $last) ?: [] as $line) {
        if (! str_contains($line, ':')) {
            continue;
        }
        [$name, $value] = explode(':', $line, 2);
        $headers[trim($name)] = trim($value);
    }

    return $headers;
}

function updateEndpointDescription(ApiEndpoint $endpoint, string $domain, string $testedAt, string $body): void
{
    $decoded = json_decode($body, true);
    $sample = json_last_error() === JSON_ERROR_NONE
        ? samplePayload($decoded)
        : [
            'status' => 'success',
            'body_type' => 'non_json',
            'body_preview' => mb_substr($body, 0, 500),
        ];

    $json = json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $description = trim((string) $endpoint->description);
    $block = "<!-- xyz-live-example:start -->\n"
        ."## Example success response\n\n"
        ."Tested against `https://{$domain}` at `{$testedAt}`. Long arrays are shortened to the first two items for readability.\n\n"
        ."```json\n{$json}\n```\n"
        ."<!-- xyz-live-example:end -->";

    $description = preg_replace('/<!-- xyz-live-example:start -->.*<!-- xyz-live-example:end -->/s', $block, $description, count: $replaced);
    if ($replaced === 0) {
        $description = trim($description)."\n\n".$block;
    }

    $endpoint->forceFill(['description' => trim($description)])->save();
}

function samplePayload(mixed $value, int $depth = 0): mixed
{
    if ($depth > 5) {
        return is_array($value) ? '[nested]' : $value;
    }

    if (is_array($value)) {
        if (array_is_list($value)) {
            return array_map(fn ($item) => samplePayload($item, $depth + 1), array_slice($value, 0, 2));
        }

        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = samplePayload($item, $depth + 1);
        }
        return $out;
    }

    if (is_string($value) && mb_strlen($value) > 400) {
        return mb_substr($value, 0, 400).'...';
    }

    return $value;
}

function rewriteReport(string $path, string $domain, string $testedAt): void
{
    $latest = ApiEndpointRun::query()
        ->selectRaw('MAX(id) id')
        ->groupBy('api_endpoint_id');

    $runs = ApiEndpointRun::query()
        ->whereIn('id', $latest)
        ->get()
        ->keyBy('api_endpoint_id');

    $successes = 0;
    $failures = 0;
    $skipped = 0;
    $rows = [];

    foreach (ApiEndpoint::query()->where('is_orphaned', false)->orderBy('uri')->orderByRaw("FIELD(method, 'GET', 'POST', 'PATCH', 'PUT', 'DELETE')")->get() as $endpoint) {
        $authType = authTypeFor($endpoint);

        if ($endpoint->uri === 'api/v1/auth/google') {
            $skipped++;
            $rows[] = [$endpoint->method, "https://{$domain}/{$endpoint->uri}", 'Skipped', $authType, '', 'Skipped per request: Google auth does not need live testing.'];
            continue;
        }

        $run = $runs->get($endpoint->id);
        $passed = $run && $run->response_status >= 200 && $run->response_status < 300;
        $passed ? $successes++ : $failures++;

        $rows[] = [
            $endpoint->method,
            $run?->request_uri ?? "https://{$domain}/{$endpoint->uri}",
            $passed ? 'Passed (`'.$run->response_status.'`)' : 'Failed (`'.($run?->response_status ?? 'ERR').'`)',
            $authType,
            $passed ? '' : failureReason($run),
            noteFor($endpoint, $passed, $run),
        ];
    }

    $lines = [
        '# xyz.fewaoms.com Live API Audit',
        '',
        '- Domain: `https://'.$domain.'`',
        '- Tested at: `'.$testedAt.'`',
        '- Passed: `'.$successes.'`',
        '- Failed: `'.$failures.'`',
        '- Skipped: `'.$skipped.'`',
        '- Notes: mutating endpoints were sent with the signed API tester dry-run header where possible; successful response examples were written to the superadmin API docs description field.',
        '',
        '| Method | URL | Pass/Failed | Auth Type | Failed Reason | Note |',
        '|---|---|---|---|---|---|',
    ];

    foreach ($rows as $row) {
        $lines[] = '| `'.$row[0].'` | `'.$row[1].'` | '.$row[2].' | '.$row[3].' | '.tableCell($row[4]).' | '.tableCell($row[5]).' |';
    }

    file_put_contents($path, implode("\n", $lines)."\n");
}

function authTypeFor(ApiEndpoint $endpoint): string
{
    $middleware = $endpoint->middleware ?? [];
    if (in_array('ensure.member', $middleware, true)) {
        return 'member';
    }
    if ((bool) $endpoint->auth_required) {
        return 'registered';
    }
    return 'public';
}

function failureReason(?ApiEndpointRun $run): string
{
    if (! $run) {
        return 'No run recorded.';
    }

    $decoded = json_decode((string) $run->response_body, true);
    if (is_array($decoded)) {
        return data_get($decoded, 'error.message')
            ?: data_get($decoded, 'message')
            ?: ('HTTP '.$run->response_status);
    }

    return 'HTTP '.$run->response_status.' '.mb_substr(strip_tags((string) $run->response_body), 0, 160);
}

function noteFor(ApiEndpoint $endpoint, bool $passed, ?ApiEndpointRun $run): string
{
    if ($passed && in_array($endpoint->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return 'Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload.';
    }
    if ($passed) {
        return 'Example response added to superadmin API docs description.';
    }
    if (str_contains($endpoint->uri, 'esewa')) {
        return 'Requires live eSewa tenant configuration.';
    }
    if ($endpoint->uri === 'api/v1/payments/webhook') {
        return 'Requires a valid gateway webhook signature.';
    }
    if ($run?->response_status === 429) {
        return 'Rate limited by live auth throttle during testing.';
    }

    return '';
}

function tableCell(?string $value): string
{
    return str_replace(["\n", '|'], [' ', '\\|'], trim((string) $value));
}
