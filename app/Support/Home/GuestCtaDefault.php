<?php

namespace App\Support\Home;

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Support\Settings\Settings;

/**
 * Single source of truth for the public-home guest CTA box's setting key and
 * its ONE tenant-scoped default.
 *
 * The GLOBAL default is OFF: the view reads `Settings::get(self::SETTING_KEY,
 * false)` and the admin toggle mounts to `false`, so guests on every tenant
 * see nothing until an admin flips it. Rolpali is the sole exception, seeded ON
 * out of the box by a tenant data migration that calls seedForTenant().
 *
 * This codebase deliberately does NOT hardcode `rolpali` in FEATURE logic
 * (features are per-tenant toggles — see AddressConfig). The tenant id lives
 * here ONLY as a one-time seed target for the default value; the runtime CTA
 * logic reads the neutral AppSetting, never this constant.
 */
class GuestCtaDefault
{
    /** AppSetting key gating the public-home guest CTA box (per-tenant). */
    public const SETTING_KEY = 'home.guest_cta.enabled';

    /**
     * The single tenant that ships with the guest CTA ON out of the box.
     *
     * Matched against BOTH the tenant primary key (id) and its unique slug:
     * `--tenant=rolpali-sewa` is used interchangeably as either across the
     * codebase (see EnsurePositionRegistrationFieldCommand), and the tenants
     * table has id (string PK) + a unique slug.
     */
    public const ROLPALI_TENANT = 'rolpali-sewa';

    /**
     * True ONLY for the Rolpali tenant. Pure identity check — no DB access, no
     * side effects — so it can never enable the CTA anywhere else.
     */
    public static function isRolpali(?Tenant $tenant): bool
    {
        if ($tenant === null) {
            return false;
        }

        return $tenant->getTenantKey() === self::ROLPALI_TENANT
            || $tenant->slug === self::ROLPALI_TENANT;
    }

    /**
     * Seed the guest-CTA-ON default into the CURRENT tenant DB, but ONLY when
     * that tenant is Rolpali. Returns whether it wrote.
     *
     * A no-op (returns false) for every other tenant — this is precisely what
     * keeps the seeding migration from flipping the flag fleet-wide: the write
     * only ever lands in Rolpali's own app_settings row.
     *
     * Idempotent: skips when any value is already stored for the key, so a
     * re-run — or an admin who toggled it first — is never clobbered.
     */
    public static function seedForTenant(?Tenant $tenant): bool
    {
        if (! self::isRolpali($tenant)) {
            return false;
        }

        if (AppSetting::query()->where('key', self::SETTING_KEY)->exists()) {
            return false;
        }

        AppSetting::updateValue(self::SETTING_KEY, ['value_bool' => true]);
        Settings::flushCache();

        return true;
    }
}
