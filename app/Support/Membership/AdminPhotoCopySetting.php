<?php

namespace App\Support\Membership;

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Support\Settings\Settings;

/**
 * Single source of truth for the "copy an admin-created member's uploaded
 * applicant photo onto their profile" AppSetting key, and its ONE
 * tenant-scoped default-on seed.
 *
 * The GLOBAL default is OFF — AdminOnboardService::onboard() reads
 * isEnabled() (which wraps Settings::getBool(self::SETTING_KEY, false)), so
 * every tenant keeps today's behaviour (no copy on admin-create) until a
 * superadmin flips the toggle. Rolpali is the sole tenant seeded ON out of
 * the box, by a dedicated tenant data migration that calls seedForTenant() —
 * mirroring the established App\Support\Home\GuestCtaDefault /
 * App\Support\IdCards\RolpaliContactFieldRemoval precedent exactly (same
 * ROLPALI_TENANT identity, same seed-once semantics).
 *
 * This class deliberately does NOT hardcode `rolpali-sewa` in the FEATURE
 * logic (App\Support\Membership\ProfilePhotoCopier / AdminOnboardService) —
 * the tenant id lives here ONLY as a one-time seed target for the default
 * value; the runtime copy logic reads the neutral AppSetting, never this
 * constant.
 */
class AdminPhotoCopySetting
{
    /** AppSetting key gating the admin-manual-add photo copy (per-tenant). */
    public const SETTING_KEY = 'membership.photo.copy_applicant_photo_on_admin_create';

    /**
     * The single tenant that ships with this ON out of the box.
     *
     * Matched against BOTH the tenant primary key (id) and its unique slug,
     * mirroring GuestCtaDefault::ROLPALI_TENANT /
     * RolpaliContactFieldRemoval::ROLPALI_TENANT.
     */
    public const ROLPALI_TENANT = 'rolpali-sewa';

    /** Whether the setting is currently ON for the tenant bound to this request. */
    public static function isEnabled(): bool
    {
        return (bool) Settings::getBool(self::SETTING_KEY, false);
    }

    /**
     * True ONLY for the Rolpali tenant. Pure identity check — no DB access, no
     * side effects — so it can never enable the copy anywhere else.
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
     * Seed the copy-ON default into the CURRENT tenant DB, but ONLY when that
     * tenant is Rolpali. Returns whether it wrote.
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
