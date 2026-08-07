<?php

namespace App\Services\Superadmin\ApiTester;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route as RouteObject;
use ReflectionMethod;

class RouteIntrospector
{
    /**
     * Describe a Laravel route as the columns of an api_endpoints row.
     *
     * @return array<string, mixed>
     */
    public function describe(RouteObject $route): array
    {
        $action = $route->getAction();
        $controllerAction = is_string($action['uses'] ?? null) ? $action['uses'] : null;

        return [
            'method' => $this->primaryMethod($route),
            'uri' => $route->uri(),
            'route_name' => $route->getName(),
            'controller_action' => $controllerAction,
            'middleware' => array_values($route->gatherMiddleware()),
            'tag' => $this->deriveTag($controllerAction, $route->getName()),
            'auth_required' => $this->isAuthed($route->gatherMiddleware()),
            'path_params' => $this->extractPathParams($route->uri()),
            'request_rules' => $this->introspectRules($route),
            'summary' => $this->phpdocSummary($route),
        ];
    }

    private function primaryMethod(RouteObject $route): string
    {
        $methods = $route->methods();
        if (($methods[0] ?? null) === 'HEAD') {
            return $methods[1] ?? 'GET';
        }
        return $methods[0] ?? 'GET';
    }

    private function deriveTag(?string $controllerAction, ?string $routeName): string
    {
        if ($controllerAction && str_contains($controllerAction, '\\')) {
            $class = explode('@', $controllerAction)[0];
            // First preference: folder segment in real API controllers hierarchy
            if (preg_match('#Controllers\\\\Api\\\\V1\\\\([^\\\\]+)\\\\#', $class, $m)) {
                return $m[1];
            }
        }

        // Second preference: route name second segment (e.g. tenant-api.members.show → Members)
        if ($routeName && str_contains($routeName, '.')) {
            $parts = explode('.', $routeName);
            return ucfirst($parts[1] ?? 'General');
        }

        // Last resort: strip Controller suffix from class basename
        if ($controllerAction && str_contains($controllerAction, '\\')) {
            $class = explode('@', $controllerAction)[0];
            $short = class_basename($class);
            return preg_replace('/Controller$/', '', $short) ?: 'General';
        }

        return 'General';
    }

    /**
     * @param  array<int, string>  $middleware
     */
    private function isAuthed(array $middleware): bool
    {
        foreach ($middleware as $m) {
            if (str_starts_with($m, 'auth:') || $m === 'auth') {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array<int, array{name: string, type: string}>
     */
    private function extractPathParams(string $uri): array
    {
        preg_match_all('/\{(\w+)\??\}/', $uri, $matches);
        return array_map(fn ($name) => ['name' => $name, 'type' => 'string'], $matches[1]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function introspectRules(RouteObject $route): ?array
    {
        $action = $route->getAction();
        if (! is_string($action['uses'] ?? null) || ! str_contains($action['uses'], '@')) {
            return null;
        }

        [$class, $method] = explode('@', $action['uses']);

        if (! class_exists($class)) {
            return null;
        }

        try {
            $rm = new ReflectionMethod($class, $method);
        } catch (\Throwable) {
            return null;
        }

        foreach ($rm->getParameters() as $param) {
            $type = $param->getType();
            if (! $type || ! ($type instanceof \ReflectionNamedType) || $type->isBuiltin()) {
                continue;
            }

            $typeName = $type->getName();
            if (! class_exists($typeName)) {
                continue;
            }

            // Direct instantiation: app($cls) triggers FormRequest's validation
            // lifecycle (HttpResponseException) outside an HTTP request, swallowing
            // rules. `new` returns the rules array without resolving validators.
            if (is_subclass_of($typeName, FormRequest::class)) {
                try {
                    return (new $typeName)->rules();
                } catch (\Throwable) {
                    // Fall through to inline-validate parsing.
                }
            }
        }

        return $this->extractInlineValidateRules($rm);
    }

    /**
     * Parses the controller method's AST for the first `$request->validate([...])`
     * call and returns its literal rule array. Non-literal values (ternary, fn calls,
     * variables) collapse to an empty list — the field still appears in the scaffold
     * but with no type hints, which is strictly better than missing the field.
     *
     * @return array<string, mixed>|null
     */
    private function extractInlineValidateRules(ReflectionMethod $rm): ?array
    {
        if (! class_exists(\PhpParser\ParserFactory::class)) {
            return null;
        }

        $filename = $rm->getFileName();
        if (! $filename || ! is_readable($filename)) {
            return null;
        }

        $source = @file_get_contents($filename);
        if ($source === false) {
            return null;
        }

        try {
            $parser = (new \PhpParser\ParserFactory)->createForHostVersion();
            $ast = $parser->parse($source);
        } catch (\Throwable) {
            return null;
        }

        if (! $ast) {
            return null;
        }

        $methodNode = $this->findMethodNode($ast, $rm->getDeclaringClass()->getShortName(), $rm->getName());
        if (! $methodNode) {
            return null;
        }

        $rulesArray = $this->findFirstValidateCall($methodNode);
        if (! $rulesArray) {
            return null;
        }

        $rules = $this->materializeRulesArray($rulesArray);

        return $rules === [] ? null : $rules;
    }

    /**
     * @param  array<int, \PhpParser\Node>  $ast
     */
    private function findMethodNode(array $ast, string $className, string $methodName): ?\PhpParser\Node\Stmt\ClassMethod
    {
        $finder = new class($className, $methodName) extends \PhpParser\NodeVisitorAbstract {
            public ?\PhpParser\Node\Stmt\ClassMethod $found = null;

            public function __construct(private string $className, private string $methodName) {}

            public function enterNode(\PhpParser\Node $node): ?int
            {
                if ($node instanceof \PhpParser\Node\Stmt\Class_
                    && $node->name !== null
                    && (string) $node->name === $this->className
                ) {
                    foreach ($node->getMethods() as $m) {
                        if ((string) $m->name === $this->methodName) {
                            $this->found = $m;
                            return \PhpParser\NodeVisitor::STOP_TRAVERSAL;
                        }
                    }
                }
                return null;
            }
        };

        $traverser = new \PhpParser\NodeTraverser();
        $traverser->addVisitor($finder);
        $traverser->traverse($ast);

        return $finder->found;
    }

    private function findFirstValidateCall(\PhpParser\Node\Stmt\ClassMethod $methodNode): ?\PhpParser\Node\Expr\Array_
    {
        $finder = new class extends \PhpParser\NodeVisitorAbstract {
            public ?\PhpParser\Node\Expr\Array_ $rulesArray = null;

            public function enterNode(\PhpParser\Node $node): ?int
            {
                if ($this->rulesArray !== null) {
                    return \PhpParser\NodeVisitor::STOP_TRAVERSAL;
                }
                if (
                    $node instanceof \PhpParser\Node\Expr\MethodCall
                    && $node->name instanceof \PhpParser\Node\Identifier
                    && (string) $node->name === 'validate'
                    && isset($node->args[0])
                    && $node->args[0] instanceof \PhpParser\Node\Arg
                    && $node->args[0]->value instanceof \PhpParser\Node\Expr\Array_
                ) {
                    $this->rulesArray = $node->args[0]->value;
                    return \PhpParser\NodeVisitor::STOP_TRAVERSAL;
                }
                return null;
            }
        };

        $traverser = new \PhpParser\NodeTraverser();
        $traverser->addVisitor($finder);
        $traverser->traverse([$methodNode]);

        return $finder->rulesArray;
    }

    /**
     * @return array<string, list<string>>
     */
    private function materializeRulesArray(\PhpParser\Node\Expr\Array_ $array): array
    {
        $out = [];
        foreach ($array->items as $item) {
            if (! $item instanceof \PhpParser\Node\ArrayItem || $item->key === null) {
                continue;
            }
            $key = $item->key instanceof \PhpParser\Node\Scalar\String_ ? $item->key->value : null;
            if ($key === null) {
                continue;
            }

            $out[$key] = $this->literalizeRuleList($item->value);
        }
        return $out;
    }

    /**
     * @return list<string>
     */
    private function literalizeRuleList(\PhpParser\Node\Expr $expr): array
    {
        if ($expr instanceof \PhpParser\Node\Scalar\String_) {
            return [$expr->value];
        }
        if ($expr instanceof \PhpParser\Node\Expr\Array_) {
            $rules = [];
            foreach ($expr->items as $item) {
                if (! $item instanceof \PhpParser\Node\ArrayItem) {
                    continue;
                }
                if ($item->value instanceof \PhpParser\Node\Scalar\String_) {
                    $rules[] = $item->value->value;
                }
                // Skip ternary, method calls, variable refs etc. — value is an
                // expression we cannot resolve at sync time.
            }
            return $rules;
        }
        return [];
    }

    private function phpdocSummary(RouteObject $route): ?string
    {
        $action = $route->getAction();
        if (! is_string($action['uses'] ?? null) || ! str_contains($action['uses'], '@')) {
            return null;
        }
        [$class, $method] = explode('@', $action['uses']);
        if (! class_exists($class)) {
            return null;
        }

        try {
            $rm = new ReflectionMethod($class, $method);
        } catch (\Throwable) {
            return null;
        }

        $doc = $rm->getDocComment();
        if (! $doc) {
            return null;
        }

        $clean = trim((string) preg_replace('#/\*+|\*+/|^\s*\*\s?#m', '', $doc));
        $firstSentence = preg_split('/(?<=[.!?])\s+/', $clean, 2)[0] ?? null;
        return $firstSentence ? trim($firstSentence) : null;
    }
}
