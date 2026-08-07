<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Superadmin-authored custom page for a single tenant, rendered publicly at
 * /pages/{slug} on the tenant's domain. Stored on the CENTRAL connection —
 * mirrors TenantLegalDocument — keyed by tenant_id + slug so a single central
 * migration serves every tenant without per-tenant DB writes.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $title
 * @property string $slug lowercase kebab, unique per tenant
 * @property string|null $body sanitized HTML (Purifier richtext profile)
 * @property bool $is_published draft pages 404 publicly
 * @property int|null $updated_by superadmin_users.id
 */
class TenantCustomPage extends Model
{
    /** Pin to the central connection, same as SuperadminUser. */
    protected $connection = 'central';

    protected $table = 'tenant_custom_pages';

    protected $fillable = [
        'tenant_id',
        'title',
        'slug',
        'body',
        'is_published',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }

    /**
     * Published pages belonging to the given tenant.
     */
    public function scopePublishedFor(Builder $query, string $tenantId): Builder
    {
        return $query->where('tenant_id', $tenantId)->where('is_published', true);
    }

    /**
     * Fetch a published page by tenant + slug, or null (draft/missing/foreign
     * tenant all resolve to null — the public 404 contract).
     */
    public static function findPublished(string $tenantId, string $slug): ?self
    {
        return static::query()
            ->publishedFor($tenantId)
            ->where('slug', $slug)
            ->first();
    }
}
