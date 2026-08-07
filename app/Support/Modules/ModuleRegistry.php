<?php

namespace App\Support\Modules;

use App\Models\ModuleOverride;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ModuleRegistry
{
    /** @var Collection<string, Module>|null */
    private static ?Collection $cache = null;

    /** @var array<string, array<int, string>|null> */
    private static array $sectorKeysCache = [];

    public static function all(): Collection
    {
        if (self::$cache === null) {
            $overrides = self::loadOverrides();
            self::$cache = collect(config('modules', []))
                ->map(function (array $data, string $key) use ($overrides) {
                    if ($overrides->has($key)) {
                        $data['default_install'] = (bool) $overrides->get($key);
                    }

                    return Module::fromArray($key, $data);
                });
        }

        return self::$cache;
    }

    /** @return Collection<string, bool> */
    private static function loadOverrides(): Collection
    {
        try {
            return ModuleOverride::query()->pluck('default_install', 'module_key');
        } catch (Throwable) {
            // Table missing during early bootstrap or fresh install — manifest wins.
            return collect();
        }
    }

    public static function get(string $key): ?Module
    {
        return self::all()->get($key);
    }

    public static function exists(string $key): bool
    {
        return self::all()->has($key);
    }

    /**
     * Modules visible to a sector. The `module_sector` pivot is the canonical
     * source once a Sector row exists — superadmins manage attachments via the
     * SectorEdit page, and that pivot drives App Store visibility. The manifest
     * fallback only kicks in when no Sector row matches the key (early
     * bootstrap, fresh install, or unit tests with config-only modules).
     *
     * Tenant-locking (`only_tenants` non-empty, e.g. `ncda_business_directory`
     * and `availability_networks`, both with `default_sectors => []`) is
     * enforced here in TWO complementary steps so a locked module surfaces for
     * its allowlisted tenant(s) and for NOBODY else, regardless of how any row
     * got into the DB:
     *
     *   1. Additive overlay — locked modules belong to no sector pivot or
     *      manifest fallback, so without help they could never appear even for
     *      the tenant they're locked to. When a matching `$tenantSlug` is
     *      passed, allowlisted locked modules are appended (deduped by key).
     *   2. Final hard filter (applied on EVERY path, including the early
     *      `$tenantSlug === null` return) — a module with a non-empty
     *      `only_tenants` is kept IFF `$tenantSlug` is one of its allowlisted
     *      slugs; otherwise it is rejected no matter how it entered `$result`
     *      (a stray `module_sector` pivot row, or a `*` manifest fallback).
     *
     * Net effect: `null` tenant (central / tenant-create preview) ⇒ all locked
     * modules excluded; a non-allowlisted tenant ⇒ excluded even with a stray
     * pivot row; an allowlisted tenant ⇒ included. Callers passing `null`
     * (`ModuleStateService`, `ModulesReseedExistingCommand`, `TenantForm`
     * preview) never receive a locked module — which is exactly the guarantee
     * their docblocks assume.
     *
     * Step 3 applies the INVERSE lock, `exclude_tenants` (a denylist — see
     * Module::excludesTenant()). A shared, sector-attached module that names
     * `$tenantSlug` in `exclude_tenants` is SUBTRACTED here, so it never
     * appears in that tenant's App Store or in its Superadmin module list even
     * though the sector pivot legitimately carries it for its sibling tenants.
     * This is the root-cause guard for `business_directory` on `ncda`: the
     * pharma↔business_directory pivot must stay (tenants `002` / `api` use it),
     * so the one tenant that must never hold it is filtered out by slug. A
     * `null` tenant identifies nobody, so nothing is subtracted — central and
     * tenant-create previews still list the module for everyone else.
     */
    public static function forSector(string $sectorKey, ?string $tenantSlug = null): Collection
    {
        $keys = self::sectorModuleKeys($sectorKey);

        if ($keys === null) {
            $result = self::all()->filter(fn (Module $m) => $m->belongsToSector($sectorKey))->values();
        } else {
            $byKey = self::all();

            $result = collect($keys)
                ->map(fn (string $k) => $byKey->get($k))
                ->filter()
                ->values();
        }

        // Step 1 — additive overlay for an allowlisted tenant.
        if ($tenantSlug !== null) {
            $existingKeys = $result->pluck('key')->all();

            $result = $result->concat(
                self::all()->filter(
                    fn (Module $m) => $m->onlyTenants !== []
                        && in_array($tenantSlug, $m->onlyTenants, true)
                        && ! in_array($m->key, $existingKeys, true)
                )
            )->values();
        }

        // Step 2 — final hard filter, on every code path. A tenant-locked
        // module is visible only when resolving for one of its allowlisted
        // tenants; every other case (null tenant, non-allowlisted tenant, stray
        // pivot row) is rejected here.
        //
        // Step 3 — the inverse: SUBTRACT any module that denylists this tenant
        // (`exclude_tenants`). Runs on every path too, so a sector pivot row or
        // a `*` manifest fallback cannot smuggle the module back in.
        return $result->reject(
            fn (Module $m) => ($m->onlyTenants !== []
                && ! ($tenantSlug !== null && in_array($tenantSlug, $m->onlyTenants, true)))
                || $m->excludesTenant($tenantSlug)
        )->values();
    }

    /**
     * Read the canonical DB-pivot list of modules for a sector. Returns `null`
     * to signal "use manifest fallback" (sector unknown or DB unavailable).
     *
     * @return array<int, string>|null
     */
    private static function sectorModuleKeys(string $sectorKey): ?array
    {
        if (array_key_exists($sectorKey, self::$sectorKeysCache)) {
            return self::$sectorKeysCache[$sectorKey];
        }

        try {
            $sectorId = DB::connection('central')->table('sectors')
                ->where('key', $sectorKey)
                ->value('id');

            if ($sectorId === null) {
                return self::$sectorKeysCache[$sectorKey] = null;
            }

            $keys = DB::connection('central')->table('module_sector')
                ->where('sector_id', $sectorId)
                ->orderBy('sort_order')
                ->orderBy('module_key')
                ->pluck('module_key')
                ->all();

            return self::$sectorKeysCache[$sectorKey] = $keys;
        } catch (Throwable) {
            return self::$sectorKeysCache[$sectorKey] = null;
        }
    }

    public static function dependents(string $key): Collection
    {
        return self::all()->filter(fn (Module $m) => in_array($key, $m->requires, true))->values();
    }

    /** Test helper — clears the static cache so config overrides take effect. */
    public static function flush(): void
    {
        self::$cache = null;
        self::$sectorKeysCache = [];
    }
}
