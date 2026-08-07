<?php

namespace App\Services\Modules\Exceptions;

/**
 * Thrown when a tenant listed in a module's `exclude_tenants` denylist
 * (config/modules.php) tries to INSTALL that module.
 *
 * The inverse of SectorDoesNotAllowException's `only_tenants` refusal: there,
 * a module is locked TO a tenant; here, a shared module is locked AWAY from
 * one. See Module::excludesTenant() for why the denylist exists (the
 * business_directory ↔ ncda duplicate).
 *
 * Uninstalls never throw this — removal must always be possible.
 */
class TenantExcludedException extends \RuntimeException
{
    public string $moduleKey;

    public ?string $tenantSlug;

    public function __construct(string $moduleKey, ?string $tenantSlug)
    {
        $this->moduleKey = $moduleKey;
        $this->tenantSlug = $tenantSlug;

        $who = $tenantSlug !== null ? "tenant '{$tenantSlug}'" : 'this tenant';
        parent::__construct(
            "Cannot install '{$moduleKey}': {$who} is excluded from this module (exclude_tenants)."
        );
    }
}
