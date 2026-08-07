<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantSecretAudit extends Model
{
    protected $connection = 'central';
    protected $table = 'tenant_secret_audits';
    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'secret_key', 'action',
        'actor_id', 'actor_type',
        'sha256_before', 'sha256_after',
        'ip', 'user_agent', 'created_at',
    ];

    public static function log(
        Tenant $tenant,
        string $key,
        string $action,
        ?int $actorId = null,
        ?string $actorType = null,
        ?string $valueBefore = null,
        ?string $valueAfter = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): self {
        return self::create([
            'tenant_id' => $tenant->id,
            'secret_key' => $key,
            'action' => $action,
            'actor_id' => $actorId,
            'actor_type' => $actorType,
            'sha256_before' => $valueBefore !== null ? hash('sha256', $valueBefore) : null,
            'sha256_after' => $valueAfter !== null ? hash('sha256', $valueAfter) : null,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }
}
