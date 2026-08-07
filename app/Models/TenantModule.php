<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantModule extends Model
{
    protected $connection = 'central';

    protected $table = 'tenant_module';

    protected $fillable = [
        'tenant_id', 'module_key', 'is_installed', 'is_locked_by_plan',
        'installed_at', 'uninstalled_at', 'installed_by_admin_user_id',
        'install_metadata',
    ];

    protected $casts = [
        'is_installed' => 'boolean',
        'is_locked_by_plan' => 'boolean',
        'installed_at' => 'datetime',
        'uninstalled_at' => 'datetime',
        'install_metadata' => 'array',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
