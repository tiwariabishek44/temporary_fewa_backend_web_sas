<?php

namespace App\Support\SubOrgs;

use App\Models\SubOrg;

/**
 * Request-scoped holder for the "current sub-organization" — analogous to
 * stancl/tenancy's tenant() but one level down (a sub-org nested inside a
 * parent tenant's own DB). Defaults to null, meaning the "master" context
 * (no sub-org selected). Task 8's global scope and Task 9's resolution
 * middleware set/read this via the current_sub_org() helper below.
 */
class SubOrgContext
{
    protected static ?SubOrg $current = null;

    public static function set(?SubOrg $subOrg): void
    {
        static::$current = $subOrg;
    }

    public static function get(): ?SubOrg
    {
        return static::$current;
    }

    public static function clear(): void
    {
        static::$current = null;
    }
}
