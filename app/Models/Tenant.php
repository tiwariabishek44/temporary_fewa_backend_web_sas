<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains, SoftDeletes;

    protected $casts = [
        'data' => 'array',
        'settings' => 'array',
        'platform_settings' => 'array',
        'trial_ends_at' => 'datetime',
        'suspended_at' => 'datetime',
        'deletion_requested_at' => 'datetime',
        'deletion_scheduled_at' => 'datetime',
        'storage_used_bytes' => 'integer',
        'max_suborgs' => 'integer',
        'is_system' => 'boolean',
    ];

    // 2026-05-15: dropped status_stripe / timeline_strip / compact_inline
    // from the lineup after the initial designs felt off. Tenants that
    // still have those keys saved auto-fall-back to progress_bar via the
    // unknown-value branch in getRenewalCardVariantAttribute().
    public const RENEWAL_CARD_VARIANTS = [
        'progress_bar',    // A — editorial / default
        'stat_tiles',      // B — brutalist
        'premium_dark',    // E — glass / luxury
        'document_style',  // G — certificate
    ];

    public const DEFAULT_RENEWAL_CARD_VARIANT = 'progress_bar';

    public const PLATFORM_UI_SCHEMA_VERSION = 1;

    public function getRenewalCardVariantAttribute(): string
    {
        $value = data_get($this->platform_settings, 'ui.renewal_card_variant');

        return in_array($value, self::RENEWAL_CARD_VARIANTS, true)
            ? $value
            : self::DEFAULT_RENEWAL_CARD_VARIANT;
    }

    public function resolvePlatformUiConfig(): array
    {
        return [
            'schema_version' => self::PLATFORM_UI_SCHEMA_VERSION,
            'ui' => [
                'renewal_card_variant' => $this->renewal_card_variant,
            ],
        ];
    }

    protected static function booted(): void
    {
        static::forceDeleting(function (self $tenant) {
            // Only purge files when the deletion grace period has elapsed,
            // OR when no grace was scheduled (programmatic / test deletes).
            // This protects against a misclick force-delete in superadmin UI
            // wiping all tenant files instantly.
            $scheduled = $tenant->deletion_scheduled_at;
            $shouldPurge = $scheduled === null || $scheduled->isPast();

            if ($shouldPurge) {
                \App\Jobs\Tenants\PurgeTenantFiles::dispatch($tenant->id);
            }
        });
    }

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'is_system',
            'name',
            'slug',
            'sector_id',
            'status',
            'trial_ends_at',
            'suspended_at',
            'suspended_reason',
            'deletion_requested_at',
            'deletion_scheduled_at',
            'admin_email',
            'admin_name',
            'created_via',
            'settings',
            'platform_settings',
            'storage_used_bytes',
            'max_suborgs',
            'created_at',
            'updated_at',
            'deleted_at',
        ];
    }

    public function isSystem(): bool
    {
        return (bool) $this->is_system;
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    /**
     * Plural relation: every subscription record this tenant has had.
     */
    public function subscriptions()
    {
        return $this->hasMany(TenantSubscription::class);
    }

    /**
     * Convenience: the tenant's currently-effective subscription (active or
     * trial), or null if there's no active plan. Used by App Store / module
     * gating to read `included_modules`.
     */
    public function subscription()
    {
        return $this->hasOne(TenantSubscription::class)
            ->whereIn('status', ['active', 'trial'])
            ->latestOfMany();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function isTrial(): bool
    {
        return $this->status === 'trial';
    }

    public function isPendingDeletion(): bool
    {
        return $this->status === 'pending_deletion';
    }

    public function isProvisioning(): bool
    {
        return $this->status === 'provisioning';
    }

    /**
     * Whether this tenant's sector permits the given module key.
     *
     * Sector membership is the access gate (replacing the deprecated plan
     * gate). A module that isn't in the tenant's sector pivot is invisible
     * to the App Store and 403'd by the middleware. Central-context calls
     * with no sector default to false (no sector = no access).
     */
    public function sectorAllowsModule(string $key): bool
    {
        return $this->sector?->allowsModule($key) ?? false;
    }

    public function setSecret(string $key, string $value): void
    {
        // stancl VirtualColumn stores non-custom attributes as top-level virtual
        // attributes serialised into the `data` JSON column. Access via
        // getAttribute/setAttribute so VirtualColumn handles encode/decode.
        $secrets = $this->getAttribute('secrets') ?? [];
        $oldEncrypted = $secrets[$key] ?? null;
        $oldDecrypted = $oldEncrypted ? \Illuminate\Support\Facades\Crypt::decryptString($oldEncrypted) : null;
        $secrets[$key] = \Illuminate\Support\Facades\Crypt::encryptString($value);
        $this->setAttribute('secrets', $secrets);
        $this->save();

        TenantSecretAudit::log(
            tenant: $this,
            key: $key,
            action: $oldEncrypted ? 'update' : 'create',
            actorId: optional(auth('superadmin')->user())->id,
            actorType: 'superadmin',
            valueBefore: $oldDecrypted,
            valueAfter: $value,
            ip: request()?->ip(),
            userAgent: request()?->userAgent(),
        );
    }

    public function getSecret(string $key): ?string
    {
        $encrypted = ($this->getAttribute('secrets') ?? [])[$key] ?? null;

        return $encrypted ? \Illuminate\Support\Facades\Crypt::decryptString($encrypted) : null;
    }

    public function hasSecret(string $key): bool
    {
        return isset(($this->getAttribute('secrets') ?? [])[$key]);
    }

    public function forgetSecret(string $key): void
    {
        if (! $this->hasSecret($key)) {
            return;
        }
        $oldDecrypted = $this->getSecret($key);
        $secrets = $this->getAttribute('secrets') ?? [];
        unset($secrets[$key]);
        $this->setAttribute('secrets', $secrets);
        $this->save();

        TenantSecretAudit::log(
            tenant: $this,
            key: $key,
            action: 'delete',
            actorId: optional(auth('superadmin')->user())->id,
            actorType: 'superadmin',
            valueBefore: $oldDecrypted,
            valueAfter: null,
            ip: request()?->ip(),
            userAgent: request()?->userAgent(),
        );
    }

    /**
     * Branding resolved from central `tenants.data` (stancl virtual columns).
     *
     * Source of truth for pre-authentication contexts (mobile org lookup,
     * password-reset mail, suspension page) where the tenant database may
     * not be reachable. Tenant admins still own the rich `ThemeSetting`
     * model inside their own database for in-app customisation.
     *
     * To update: `$tenant->branding = [...]; $tenant->save();` — stancl
     * stores it inside the `data` JSON automatically.
     *
     * @return array{
     *     app_name: string,
     *     logo_url: ?string,
     *     primary_color: string,
     *     secondary_color: string,
     *     accent_color: ?string
     * }
     */
    public function getBranding(): array
    {
        $branding = $this->getAttribute('branding');
        $branding = is_array($branding) ? $branding : [];

        return [
            'app_name' => $branding['app_name'] ?? $this->name ?? 'Organization',
            'logo_url' => $branding['logo_url'] ?? null,
            'primary_color' => $branding['primary_color'] ?? '#0F172A',
            'secondary_color' => $branding['secondary_color'] ?? '#64748B',
            'accent_color' => $branding['accent_color'] ?? null,
        ];
    }
}
