<?php

namespace App\Services\Sdui;

use App\Models\Tenant;

/**
 * Resolves which layout a tenant renders.
 *
 * A layout is a superadmin authoring fiction — a named, reusable arrangement of
 * nav and widget keywords. It is resolved here, from the tenant, and is never
 * accepted from the client. (The `?layout=` query parameter this used to back
 * was an authorization hole: any caller could read any tenant's layout.)
 *
 * Precedence: explicit assignment → the tenant's sector default → nothing.
 *
 * This used to end with `return 'generic';`. No `generic` layout is ever seeded,
 * and `SectorSeeder` points both the `generic` and `cooperative` sectors at
 * layout keys that do not exist — so callers looked up a layout that could not
 * be found and returned `404 sdui_layout_not_found`. Not an empty screen: a dead
 * app. It was masked only because `ProvisionTenantJob` writes an explicit
 * `federation` fallback, so any tenant created outside provisioning hit it.
 *
 * Returning `null` says "this tenant has no layout assigned", which is a
 * different and more honest failure than "the layout named `generic` is missing".
 */
class SduiLayoutResolver
{
    public function resolveKey(?Tenant $tenant): ?string
    {
        if ($tenant === null) {
            return null;
        }

        $explicit = data_get($tenant->platform_settings, 'sdui.layout_key');
        if (is_string($explicit) && $explicit !== '') {
            return $explicit;
        }

        $sectorDefault = $tenant->sector?->default_layout_key;
        if (is_string($sectorDefault) && $sectorDefault !== '') {
            return $sectorDefault;
        }

        return null;
    }
}
