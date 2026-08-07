<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantTestCredential extends Model
{
    protected $connection = 'central';

    protected $table = 'tenant_test_credentials';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'is_default' => 'boolean',
            'last_rotated_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
