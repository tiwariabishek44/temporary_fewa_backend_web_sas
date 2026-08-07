<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
/** @var Kernel $kernel */
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

/** @var Router $router */
$router = $app->make('router');

const COLLECTION_PATH = __DIR__ . '/../docs/api/postman-collection.json';

$collection = json_decode(file_get_contents(COLLECTION_PATH), true, 512, JSON_THROW_ON_ERROR);

$routeMetadata = buildRouteMetadata($router);

updateCollectionItems($collection['item'], $routeMetadata);

file_put_contents(
    COLLECTION_PATH,
    json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
);

echo "Postman collection updated with request metadata.\n";

// --------------------- Functions ---------------------

function buildRouteMetadata(Router $router): array
{
    $metadata = [];
    foreach ($router->getRoutes() as $route) {
        $uri = $route->uri();
        if (!Str::startsWith($uri, 'api/')) {
            continue;
        }

        foreach ($route->methods() as $method) {
            if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                continue;
            }

            $key = $method . ' ' . $uri;
            $metadata[$key] = [
                'uri' => $uri,
                'method' => $method,
                'controller' => null,
                'action' => null,
                'body_rules' => [],
                'body_example' => null,
                'query_params' => [],
                'notes' => [],
            ];

            $action = $route->getAction();
            if (!isset($action['controller'])) {
                $metadata[$key]['notes'][] = 'Closure route - manual validation (not introspected).';
                continue;
            }

            $controllerAction = $action['controller'];
            if (str_contains($controllerAction, '@')) {
                [$class, $methodName] = explode('@', $controllerAction, 2);
            } else {
                $class = $controllerAction;
                $methodName = '__invoke';
            }

            $metadata[$key]['controller'] = $class;
            $metadata[$key]['action'] = $methodName;

            if (!class_exists($class)) {
                $metadata[$key]['notes'][] = 'Controller class not found for reflection.';
                continue;
            }

            try {
                $reflection = new ReflectionMethod($class, $methodName);
            } catch (ReflectionException $e) {
                $metadata[$key]['notes'][] = 'Reflection error: ' . $e->getMessage();
                continue;
            }

            $formRequests = [];
            foreach ($reflection->getParameters() as $parameter) {
                $type = $parameter->getType();
                if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                    continue;
                }

                $paramClass = $type->getName();
                if (!class_exists($paramClass)) {
                    continue;
                }

                $paramReflection = new ReflectionClass($paramClass);
                if ($paramReflection->isSubclassOf(FormRequest::class)) {
                    $formRequests[] = $paramClass;
                }
            }

            $bodyRules = [];
            $examplePayload = [];
            foreach ($formRequests as $formRequestClass) {
                $rulesResult = extractRulesFromFormRequest($formRequestClass, $route, $metadata[$key]['notes']);
                if ($rulesResult === null) {
                    continue;
                }

                [$rules, $example] = $rulesResult;
                $bodyRules = array_merge($bodyRules, $rules);
                $examplePayload = array_merge_recursive($examplePayload, $example);
            }

            if ($bodyRules) {
                $metadata[$key]['body_rules'] = $bodyRules;
                $metadata[$key]['body_example'] = $examplePayload ?: new stdClass();
            }

            $methodSource = extractMethodSource($reflection);
            $queryParams = detectQueryParams($methodSource);
            if ($queryParams) {
                sort($queryParams);
                $metadata[$key]['query_params'] = array_values(array_unique($queryParams));
            }

            if (!$bodyRules && in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                $metadata[$key]['notes'][] = 'No dedicated FormRequest detected; review controller validation manually.';
            }
        }
    }

    return $metadata;
}

function extractRulesFromFormRequest(string $class, $route, array &$notes): ?array
{
    try {
        /** @var FormRequest $formRequest */
        $formRequest = instantiateFormRequest($class, $route);
        $rules = $formRequest->rules();
    } catch (Throwable $e) {
        $notes[] = sprintf('Unable to inspect %s: %s', $class, $e->getMessage());
        return null;
    }

    $normalized = [];
    foreach ($rules as $field => $ruleSet) {
        $ruleStrings = normalizeRules($ruleSet);
        $normalized[$field] = implode('|', $ruleStrings);
    }

    $example = buildExamplePayload($rules);

    return [$normalized, $example];
}

function instantiateFormRequest(string $class, $route): FormRequest
{
    $base = request();
    $clone = $base->duplicate();

    /** @var FormRequest $formRequest */
    $formRequest = $class::createFromBase($clone);
    $formRequest->setContainer(app());
    $formRequest->setRedirector(app(\Illuminate\Routing\Redirector::class));
    $formRequest->setUserResolver(fn () => null);

    $formRequest->setRouteResolver(function () use ($route) {
        if (! $route) {
            return null;
        }

        return new class($route) {
            public function __construct(private $route) {}

            public function parameter($key, $default = null)
            {
                return $default ?? '1';
            }

            public function hasParameter($key)
            {
                return true;
            }
        };
    });

    return $formRequest;
}

function normalizeRules($ruleSet): array
{
    $rules = [];

    if (is_string($ruleSet)) {
        $rules = explode('|', $ruleSet);
    } elseif (is_array($ruleSet)) {
        foreach ($ruleSet as $rule) {
            if (is_string($rule)) {
                $rules = array_merge($rules, explode('|', $rule));
            } elseif (is_object($rule)) {
                if (method_exists($rule, '__toString')) {
                    $rules[] = (string) $rule;
                } elseif (method_exists($rule, 'toString')) {
                    $rules[] = $rule->toString();
                } elseif (method_exists($rule, 'values')) {
                    $rules[] = class_basename($rule) . ':' . implode(',', $rule->values());
                } else {
                    $rules[] = class_basename($rule);
                }
            }
        }
    }

    return array_values(array_unique(array_filter($rules)));
}

function buildExamplePayload(array $rules): array
{
    $example = [];

    foreach ($rules as $field => $ruleSet) {
        $ruleStrings = normalizeRules($ruleSet);
        addExampleValue($example, $field, $ruleStrings);
    }

    return $example;
}

function addExampleValue(array &$example, string $field, array $ruleStrings): void
{
    $segments = explode('.', $field);
    $current =& $example;

    foreach ($segments as $index => $segment) {
        $isLast = $index === array_key_last($segments);

        if ($segment === '*') {
            if (!isset($current[0])) {
                $current[0] = [];
            }
            $current =& $current[0];
            continue;
        }

        if ($isLast) {
            if (in_array('array', $ruleStrings, true)) {
                $current[$segment] = $current[$segment] ?? [];
            } else {
                $current[$segment] = determineSampleValue($segment, $ruleStrings);
            }
        } else {
            if (!isset($current[$segment]) || !is_array($current[$segment])) {
                $current[$segment] = [];
            }
            $current =& $current[$segment];
        }
    }
}

function determineSampleValue(string $field, array $rules)
{
    $joined = strtolower(implode('|', $rules));

    if (str_contains($joined, 'email')) {
        return 'user@example.com';
    }

    if (str_contains($joined, 'boolean') || str_contains($joined, 'accepted')) {
        return true;
    }

    if (str_contains($joined, 'integer') || str_contains($joined, 'numeric') || str_contains($joined, 'digits')) {
        return 1;
    }

    if (str_contains($joined, 'date')) {
        return '2025-01-01';
    }

    if (str_contains($joined, 'uuid')) {
        return '00000000-0000-0000-0000-000000000000';
    }

    if (str_contains($joined, 'url')) {
        return 'https://example.com';
    }

    if (str_contains($joined, 'array')) {
        return [];
    }

    if (str_contains($joined, 'file') || str_contains($joined, 'mimes')) {
        return 'base64-encoded-data';
    }

    if (str_contains($joined, 'json')) {
        return new stdClass();
    }

    return 'string';
}

function extractMethodSource(ReflectionMethod $reflection): string
{
    $file = $reflection->getFileName();
    if (! $file || ! file_exists($file)) {
        return '';
    }

    $lines = file($file);
    $start = max($reflection->getStartLine() - 1, 0);
    $length = $reflection->getEndLine() - $start;

    return implode('', array_slice($lines, $start, $length));
}

function detectQueryParams(string $source): array
{
    if ($source === '') {
        return [];
    }

    $params = [];

    $patterns = [
        "/->(query|boolean|integer|string|get|input|has|filled|whenFilled|enum|file)\(\s*'([^']+)'/",
        '/->(query|boolean|integer|string|get|input|has|filled|whenFilled|enum|file)\(\s*\"([^\"]+)\"/'
    ];

    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $source, $matches)) {
            foreach ($matches[2] as $param) {
                $params[] = $param;
            }
        }
    }

    // Handle ->only([...])
    if (preg_match_all('/->only\(\s*\[([^\]]+)\]/', $source, $matches)) {
        foreach ($matches[1] as $list) {
            if (preg_match_all('/[\'\"]([^\'\"]+)[\'\"]/', $list, $keys)) {
                foreach ($keys[1] as $key) {
                    $params[] = $key;
                }
            }
        }
    }

    if (preg_match_all('/request\(\s*[\'\"]([^\'\"]+)[\'\"]/', $source, $matches)) {
        foreach ($matches[1] as $param) {
            $params[] = $param;
        }
    }

    return array_values(array_unique($params));
}

function updateCollectionItems(array &$items, array $metadata): void
{
    foreach ($items as &$item) {
        if (isset($item['item'])) {
            updateCollectionItems($item['item'], $metadata);
            continue;
        }

        if (! isset($item['request'])) {
            continue;
        }

        $request =& $item['request'];
        $method = strtoupper($request['method'] ?? 'GET');
        $uri = normalizePostmanPath($request['url'] ?? []);
        if (! $uri) {
            continue;
        }

        $key = $method . ' ' . $uri;
        if (! isset($metadata[$key])) {
            continue;
        }

        $meta = $metadata[$key];

        $description = $request['description'] ?? '';
        $description = stripExistingAugmentation($description);
        $description = rtrim($description);

        $description .= "\n\n---\n";
        if ($meta['body_rules']) {
            $description .= "Body fields (validation):\n";
            foreach ($meta['body_rules'] as $field => $rules) {
                $description .= sprintf("- %s: %s\n", $field, $rules);
            }
        } else {
            $description .= "Body fields: none\n";
        }

        if ($meta['query_params']) {
            $description .= "Query params: " . implode(', ', $meta['query_params']) . "\n";
        } else {
            $description .= "Query params: none\n";
        }

        if ($meta['notes']) {
            $description .= "Notes:\n";
            foreach ($meta['notes'] as $note) {
                $description .= sprintf("- %s\n", $note);
            }
        }

        $request['description'] = trim($description);

        if ($meta['body_example'] !== null && isset($request['body']) && ($request['body']['mode'] ?? '') === 'raw') {
            $request['body']['raw'] = json_encode(
                $meta['body_example'] === [] ? new stdClass() : $meta['body_example'],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
            $request['body']['options']['raw']['language'] = 'json';
        }

        if (!empty($meta['query_params'])) {
            $queryEntries = [];
            foreach ($meta['query_params'] as $param) {
                $queryEntries[] = [
                    'key' => $param,
                    'value' => $request['url']['query'] ?? [] ? findExistingQueryValue($request['url']['query'], $param) : '',
                    'description' => '',
                ];
            }
            $request['url']['query'] = mergeQueryEntries($request['url']['query'] ?? [], $queryEntries);
        }
    }
}

function normalizePostmanPath($url): ?string
{
    if (is_array($url)) {
        $path = $url['path'] ?? [];
    } else {
        return null;
    }

    if (is_string($path)) {
        return ltrim($path, '/');
    }

    if (is_array($path)) {
        $segments = [];
        foreach ($path as $segment) {
            if (preg_match('/^\{\{(.+)\}\}$/', $segment, $matches)) {
                $segments[] = '{' . $matches[1] . '}';
            } else {
                $segments[] = $segment;
            }
        }
        return implode('/', $segments);
    }

    return null;
}

function stripExistingAugmentation(string $description): string
{
    $parts = preg_split('/\n---\n/', $description);
    return $parts[0] ?? $description;
}

function findExistingQueryValue(array $entries, string $key): string
{
    foreach ($entries as $entry) {
        if (($entry['key'] ?? null) === $key) {
            return $entry['value'] ?? '';
        }
    }

    return '';
}

function mergeQueryEntries(array $existing, array $newEntries): array
{
    $merged = [];
    $seen = [];

    foreach ($existing as $entry) {
        $merged[$entry['key']] = $entry;
        $seen[$entry['key']] = true;
    }

    foreach ($newEntries as $entry) {
        if (!isset($seen[$entry['key']])) {
            $merged[$entry['key']] = $entry;
        }
    }

    return array_values($merged);
}
