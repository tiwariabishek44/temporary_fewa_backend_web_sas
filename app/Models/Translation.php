<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * MASTER terminology row (Layer A), CENTRAL database.
 *
 * Represents a platform-wide override that overlays the bundled
 * lang/<locale>/<group>.php files for every tenant. Always scope='master'.
 * Per-tenant overrides use App\Models\TenantTranslation instead (tenant DB).
 */
class Translation extends Model
{
    protected $connection = 'central';

    protected $table = 'translations';

    public const SCOPE_MASTER = 'master';

    public const SCOPE_TENANT = 'tenant';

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
        'scope' => self::SCOPE_MASTER,
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
        ];
    }
}
