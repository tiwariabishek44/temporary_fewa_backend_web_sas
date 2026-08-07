<?php

declare(strict_types=1);

namespace App\Support\I18n;

use App\Models\Language;

/**
 * Request-scoped memo for the language registry's default row.
 *
 * ## Why this exists (the N+1)
 *
 * `HasTranslatableJson::localized()` and `LocalePicker::pick()` build their
 * fallback chain (requested locale → registry default → 'en') on EVERY call,
 * and each build called `Language::defaultCode()`, which was an uncached
 * `select * from languages where is_default = 1 limit 1`. With ~140 `localized()`
 * call sites — many of them inside list renders and API-resource loops — a
 * 25-row list fired 25 identical queries for a row that cannot change within a
 * request. This memo collapses that to one.
 *
 * ## Scope: container-SCOPED, not singleton, not Cache
 *
 * Registered with `$app->scoped()` in {@see \App\Providers\I18nServiceProvider},
 * so Laravel forgets it:
 *   - between HTTP requests under Octane, and
 *   - between queue jobs (`QueueServiceProvider` calls `forgetScopedInstances()`).
 *
 * That gives the memo the cheapest scope that is still correct: it can never
 * serve a default that outlived the request/job that resolved it. A superadmin
 * changing the default language is therefore picked up on the next request even
 * if no explicit flush ran. We deliberately do NOT put this in the Cache layer
 * (Redis): the `is_default` write path is a query-builder `update()` that fires
 * no model events, so a cross-request cache would depend on a flush that is easy
 * to miss — and a missed flush there would serve a stale default to every tenant
 * for the whole TTL. The worst failure mode of an in-memory memo is one extra
 * query; the worst failure mode of a stale Redis entry is a wrong language
 * platform-wide. The explicit {@see flush()} hook exists anyway (wired into
 * `LanguageRegistry::afterMutation()` and `LanguageSeeder`) so the change is also
 * visible immediately, within the writing request.
 *
 * ## Why the memo is keyed by tenancy scope
 *
 * Today `languages` lives ONLY in the central database and `Language` pins
 * `$connection = 'central'`, which `DatabaseTenancyBootstrapper` never repoints —
 * so the default language is genuinely GLOBAL and one unkeyed slot would in fact
 * be correct. We key by tenancy scope regardless, because:
 *
 *   1. A single queue job can switch tenancy repeatedly (`$tenant->run(...)`,
 *      `Tenant::all()->each->run(...)` — the standard fan-out in this codebase).
 *      `forgetScopedInstances()` fires BETWEEN jobs, not between those switches,
 *      so an unkeyed memo would carry whatever it resolved under tenant A into
 *      tenant B's context for the rest of the job.
 *   2. If `languages` is ever moved to (or shadowed per) the tenant database,
 *      an unkeyed memo silently becomes a cross-tenant data leak. This codebase
 *      has already had one cross-tenant incident (2026-05-14); the keying costs
 *      one array lookup and removes the whole class.
 *
 * Keys follow the same convention as {@see \App\Support\Cache\TenantCache}:
 * `tenant:{id}` inside tenancy, `central` outside it.
 */
class LanguageRegistryMemo
{
    /**
     * Resolved default rows, keyed by tenancy scope. A resolved-but-absent
     * default (unseeded registry) is memoized as `null` — hence array_key_exists
     * rather than isset, so the degenerate empty-registry case does not re-query
     * once per localized() call.
     *
     * @var array<string, Language|null>
     */
    private array $defaults = [];

    /**
     * The registry default row for the current tenancy scope, resolved at most
     * once per scope per request/job.
     *
     * A query failure (central DB unreachable/unmigrated) is intentionally NOT
     * memoized: it propagates to the callers, which already guard it with
     * try/catch and degrade to the 'en' rung of the fallback chain.
     */
    public function default(): ?Language
    {
        $scope = $this->scope();

        if (! array_key_exists($scope, $this->defaults)) {
            $this->defaults[$scope] = Language::query()->where('is_default', true)->first();
        }

        return $this->defaults[$scope];
    }

    /** Drop every memoized scope — call after any write that can move `is_default`. */
    public function flush(): void
    {
        $this->defaults = [];
    }

    /**
     * The current tenancy scope key. Mirrors TenantCache::key()'s convention so
     * the two agree on what "the same scope" means.
     */
    private function scope(): string
    {
        if (function_exists('tenancy') && tenancy()->initialized && ($tenant = tenant()) !== null) {
            return 'tenant:'.$tenant->getTenantKey();
        }

        return 'central';
    }
}
