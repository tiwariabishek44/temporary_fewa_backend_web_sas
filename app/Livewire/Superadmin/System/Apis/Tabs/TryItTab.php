<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use App\Models\ApiEndpointRun;
use App\Models\TenantTestCredential;
use App\Services\Superadmin\ApiTester\ApiTestRunner;
use App\Services\Superadmin\ApiTester\TargetTenantResolver;
use App\Support\ApiTester\CurlExporter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class TryItTab extends Component
{
    public int $endpointId;

    public string $runAs = 'staff';

    public ?string $customToken = null;

    public bool $dryRun = false;

    /** @var array<string, string> */
    public array $pathParams = [];

    /** @var list<array{key: string, value: string}> */
    public array $queryParams = [];

    /** @var list<array{key: string, value: string}> */
    public array $extraHeaders = [];

    public string $body = '';

    public ?int $responseStatus = null;

    public ?int $responseDurationMs = null;

    public ?string $responseBody = null;

    /** @var array<string, string> */
    public array $responseHeaders = [];

    public ?string $responseError = null;

    public string $activeResponseTab = 'body';

    protected TargetTenantResolver $tenantResolver;

    public function boot(TargetTenantResolver $tenantResolver): void
    {
        $this->tenantResolver = $tenantResolver;
    }

    #[On('tenant-changed')]
    public function refreshOnTenantChange(): void
    {
        // Force a re-render so curl, auth-info card, and autoSelectRunAs
        // pick up the new tenant's domain and credentials.
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);
        $this->runAs = $this->autoSelectRunAs($endpoint);
    }

    public function mount(int $endpointId): void
    {
        $this->endpointId = $endpointId;
        $endpoint = ApiEndpoint::findOrFail($endpointId);

        foreach ($endpoint->path_params ?? [] as $p) {
            $name = $p['name'] ?? null;
            if ($name) {
                $this->pathParams[$name] = '';
            }
        }

        $this->body = $this->scaffoldBody($endpoint);
        $this->runAs = $this->autoSelectRunAs($endpoint);
    }

    private function autoSelectRunAs(ApiEndpoint $endpoint): string
    {
        if (! $endpoint->auth_required) {
            return 'anonymous';
        }

        $domain = $this->tenantResolver->currentDomain();
        $cred = TenantTestCredential::query()
            ->whereHas('tenant.domains', fn ($q) => $q->where('domain', $domain))
            ->orderBy('label')
            ->first();

        return $cred ? strtolower($cred->label) : 'anonymous';
    }

    public function send(ApiTestRunner $runner): void
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);

        $bodyDecoded = null;
        if (in_array($endpoint->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && trim($this->body) !== '') {
            $bodyDecoded = json_decode($this->body, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->dispatch(
                    'toast',
                    type: 'error',
                    message: 'Body is not valid JSON: '.json_last_error_msg(),
                );

                return;
            }
        }

        $result = $runner->run(
            endpoint: $endpoint,
            pathParams: $this->pathParams,
            queryParams: $this->collectKvPairs($this->queryParams),
            headers: $this->collectKvPairs($this->extraHeaders),
            body: $bodyDecoded,
            runAs: $this->runAs,
            customToken: $this->customToken,
            dryRun: $this->dryRun,
            actor: auth('superadmin')->user(),
            targetDomain: $this->tenantResolver->currentDomain(),
        );

        $this->responseStatus = $result->status;
        $this->responseDurationMs = $result->durationMs;
        $this->responseHeaders = $result->headers;
        $this->responseBody = $result->body;
        $this->responseError = $result->error;
    }

    public function addQueryParam(): void
    {
        $this->queryParams[] = ['key' => '', 'value' => ''];
    }

    public function removeQueryParam(int $index): void
    {
        unset($this->queryParams[$index]);
        $this->queryParams = array_values($this->queryParams);
    }

    public function addHeader(): void
    {
        $this->extraHeaders[] = ['key' => '', 'value' => ''];
    }

    public function removeHeader(int $index): void
    {
        unset($this->extraHeaders[$index]);
        $this->extraHeaders = array_values($this->extraHeaders);
    }

    public function resetBody(): void
    {
        $this->body = $this->scaffoldBody(ApiEndpoint::findOrFail($this->endpointId));
    }

    public function pinLastRunToHistory(): void
    {
        $latest = ApiEndpointRun::where('api_endpoint_id', $this->endpointId)
            ->latest()
            ->first();

        if ($latest) {
            $latest->update(['pinned' => true]);
            $this->dispatch('toast', type: 'success', message: 'Run pinned.');
        }
    }

    public function saveAsFixture(string $name): void
    {
        if ($this->responseStatus === null) {
            return;
        }

        $endpoint = ApiEndpoint::findOrFail($this->endpointId);

        ApiEndpointFixture::updateOrCreate(
            ['api_endpoint_id' => $endpoint->id, 'name' => $name],
            [
                'request_payload' => $this->body !== '' ? (json_decode($this->body, true) ?: null) : null,
                'response_status' => $this->responseStatus,
                'response_headers' => $this->responseHeaders,
                'response_body' => $this->responseBody,
                'created_by_admin_user_id' => auth('superadmin')->id(),
            ]
        );

        $this->dispatch('toast', type: 'success', message: 'Saved as fixture.');
    }

    #[Computed]
    public function prettyResponseBody(): string
    {
        $body = (string) ($this->responseBody ?? '');
        if ($body === '') {
            return '';
        }

        $decoded = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $body;
        }

        // Some upstreams double-encode JSON as a string payload. Unwrap once.
        if (is_string($decoded)) {
            $inner = json_decode($decoded, true);
            if (json_last_error() === JSON_ERROR_NONE && (is_array($inner) || is_object($inner))) {
                $decoded = $inner;
            }
        }

        $pretty = json_encode(
            $decoded,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return $pretty === false ? $body : $pretty;
    }

    #[Computed]
    public function authMode(): string
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);
        if (! $endpoint->auth_required) {
            return 'none';
        }
        return $this->runAs === 'anonymous' ? 'missing' : 'auto';
    }

    #[Computed]
    public function curl(): string
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);

        $url = 'https://'.$this->tenantResolver->currentDomain()
            .'/'.$this->substituteUri($endpoint->uri);

        $query = $this->collectKvPairs($this->queryParams);
        if ($query) {
            $url .= '?'.http_build_query($query);
        }

        $headers = array_merge(
            ['Accept' => 'application/json'],
            $this->collectKvPairs($this->extraHeaders),
        );

        if ($this->runAs !== 'anonymous') {
            $headers['Authorization'] = 'Bearer <token>';
        }

        if ($this->dryRun) {
            $headers['X-Tester-Dry-Run'] = '1';
        }

        return CurlExporter::build(
            $endpoint,
            $url,
            $headers,
            $this->body !== '' ? $this->body : null,
        );
    }

    private function scaffoldBody(ApiEndpoint $endpoint): string
    {
        if (empty($endpoint->request_rules)) {
            return '';
        }

        $scaffold = [];
        foreach ($endpoint->request_rules as $field => $rules) {
            $normalized = $this->normalizeRules($rules);
            $this->setNested($scaffold, (string) $field, $this->placeholderForField((string) $field, $normalized));
        }

        return (string) json_encode(
            $scaffold,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @return list<string>
     */
    private function normalizeRules(mixed $rules): array
    {
        if (is_string($rules)) {
            $rules = explode('|', $rules);
        }
        if (! is_array($rules)) {
            return [];
        }
        return array_values(array_filter(
            array_map(fn ($r) => is_string($r) ? strtolower($r) : null, $rules),
            fn ($r) => $r !== null,
        ));
    }

    /**
     * @param  list<string>  $rules
     */
    private function placeholderForField(string $name, array $rules): mixed
    {
        $has = function (string $needle) use ($rules): bool {
            foreach ($rules as $r) {
                if ($r === $needle || str_starts_with($r, $needle.':')) {
                    return true;
                }
            }
            return false;
        };

        if ($has('boolean')) {
            return false;
        }
        if ($has('accepted')) {
            return true;
        }
        if ($has('file') || $has('image')) {
            return null;
        }
        if ($has('uuid')) {
            return '00000000-0000-0000-0000-000000000000';
        }
        if ($has('array')) {
            return [];
        }

        $segment = strtolower((string) (array_reverse(explode('.', $name))[0] ?? $name));
        if ($has('email') || str_contains($segment, 'email')) {
            return 'user@example.com';
        }
        if ($has('url') || $has('active_url') || str_contains($segment, 'url')) {
            return 'https://example.com';
        }
        if ($has('date') || $has('date_format') || str_ends_with($segment, '_at')) {
            return now()->toIso8601String();
        }
        if ($segment === 'id' || str_ends_with($segment, '_id')) {
            return 1;
        }
        if ($segment === 'lat' || str_ends_with($segment, '_lat') || str_ends_with($segment, 'latitude')) {
            return 27.7172;
        }
        if ($segment === 'lng' || str_ends_with($segment, '_lng') || str_ends_with($segment, '_lon') || str_ends_with($segment, '_long') || str_ends_with($segment, 'longitude')) {
            return 85.324;
        }
        if (str_contains($segment, 'phone') || str_contains($segment, 'mobile')) {
            return '9800000000';
        }
        if (str_contains($segment, 'password')) {
            return '';
        }

        if ($has('integer') || $has('numeric')) {
            return 0;
        }

        return '';
    }

    /**
     * Walks a dot-notated path and writes the leaf placeholder. Treats `*` as
     * "first element of an array". Never overwrites an already-built container
     * with a scalar leaf, so processing order between `documents` and
     * `documents.*.code` does not matter.
     */
    private function setNested(array &$target, string $path, mixed $value): void
    {
        $segments = explode('.', $path);
        $last = array_pop($segments);
        $cursor = &$target;

        foreach ($segments as $segment) {
            if ($segment === '*') {
                if (! isset($cursor[0]) || ! is_array($cursor[0])) {
                    $cursor[0] = [];
                }
                $cursor = &$cursor[0];
                continue;
            }
            if (! isset($cursor[$segment]) || ! is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }
            $cursor = &$cursor[$segment];
        }

        if ($last === '*') {
            if (! isset($cursor[0])) {
                $cursor[0] = $value;
            }
            return;
        }

        if (array_key_exists($last, $cursor) && is_array($cursor[$last]) && ! is_array($value)) {
            return;
        }

        $cursor[$last] = $value;
    }

    private function substituteUri(string $uri): string
    {
        foreach ($this->pathParams as $k => $v) {
            $value = rawurlencode((string) $v);
            $uri = str_replace('{'.$k.'}', $value, $uri);
            $uri = str_replace('{'.$k.'?}', $value, $uri);
        }

        return $uri;
    }

    /**
     * @param  list<array{key: string, value: string}>  $rows
     * @return array<string, string>
     */
    private function collectKvPairs(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $key = $row['key'] ?? '';
            if ($key !== '') {
                $out[$key] = (string) ($row['value'] ?? '');
            }
        }

        return $out;
    }

    public function render(): View
    {
        return view('livewire.superadmin.system.apis.tabs.try-it-tab', [
            'endpoint' => ApiEndpoint::findOrFail($this->endpointId),
            'targetDomain' => $this->tenantResolver->currentDomain(),
        ]);
    }
}
