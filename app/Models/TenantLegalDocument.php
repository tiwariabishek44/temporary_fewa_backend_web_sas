<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Superadmin-authored legal document for a single tenant (Privacy Policy or
 * Terms & Conditions). Stored on the CENTRAL connection — mirrors
 * SuperadminUser's connection pinning — keyed by tenant_id + type so a single
 * central migration serves every tenant without per-tenant DB writes.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $type 'privacy' | 'terms'
 * @property string|null $body sanitized HTML
 * @property int|null $updated_by superadmin_users.id
 */
class TenantLegalDocument extends Model
{
    use HasFactory;

    /** Pin to the central connection, same as SuperadminUser. */
    protected $connection = 'central';

    protected $table = 'tenant_legal_documents';

    public const TYPE_PRIVACY = 'privacy';

    public const TYPE_TERMS = 'terms';

    /** @var array<int, string> */
    public const TYPES = [self::TYPE_PRIVACY, self::TYPE_TERMS];

    protected $fillable = [
        'tenant_id',
        'type',
        'body',
        'updated_by',
    ];

    /**
     * Fetch the stored body for a tenant + type, or null when never authored.
     */
    public static function bodyFor(string $tenantId, string $type): ?string
    {
        return static::query()
            ->where('tenant_id', $tenantId)
            ->where('type', $type)
            ->value('body');
    }
}
