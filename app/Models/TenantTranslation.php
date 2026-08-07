<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * TENANT terminology override (Layer A). Lives in the current tenant's own
 * database on the DEFAULT connection — under stancl database-per-tenant the
 * default connection is swapped to the active tenant's DB, so no tenant_id
 * scoping is needed. Always scope='tenant'.
 *
 * Shares the `translations` table shape with the central master store; the two
 * are distinct models only because they live on different connections/DBs.
 */
class TenantTranslation extends Model
{
    protected $table = 'translations';

    protected $fillable = [
        'scope',
        'tenant_id',
        'locale',
        'group',
        'key',
        'value',
        'version',
    ];

    protected $attributes = [
        'scope' => Translation::SCOPE_TENANT,
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
        ];
    }
}
