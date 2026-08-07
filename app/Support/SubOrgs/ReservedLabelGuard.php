<?php

namespace App\Support\SubOrgs;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Sub-Orgs Phase D (docs/superpowers/plans/2026-07-06-suborgs-phaseD-nested-
 * host.md §3) — defense-in-depth against the cross-tenant fallback-boot
 * failure class documented in §3.1 (mirrors the 2026-05-14 cross-tenant
 * incident): a top-level tenant slug must never collide with a live
 * sub-org's first label, and a sub-org slug must never collide with any
 * tenant slug or reserved central label.
 *
 * Sub-org rows live in per-tenant DBs, so "does any sub-org anywhere have
 * this slug" can't be answered by querying every tenant DB from a central
 * (superadmin) context. Instead this reads the CENTRAL `domains` table,
 * which is the single, authoritative index of every live, routable sub-org
 * host: `SubOrgObserver::created()` (Phase D task D8) registers a full-host
 * row with a non-null `sub_org_id` for every sub-org the moment it's
 * created, so the guard is airtight without ever touching a tenant DB.
 *
 * Both predicates are cheap, single central-connection queries — safe to
 * call from validation-rule closures (TenantForm/SubOrgForm, tasks D6/D7).
 */
class ReservedLabelGuard
{
    /**
     * Labels that already identify a central host (`app.`, `admin.`,
     * `superadmin.` + the bare apex) and so can never be claimed by a
     * sub-org slug either.
     */
    public const RESERVED_WORDS = ['app', 'admin', 'superadmin'];

    /**
     * First label of every registered nested sub-org host, platform-wide,
     * lowercased + deduplicated. Rows with a null `sub_org_id` are ordinary
     * tenant master-host domains and are ignored.
     *
     * @return array<int, string>
     */
    public static function suborgLabelsInUse(): array
    {
        return Domain::query()
            ->whereNotNull('sub_org_id')
            ->pluck('domain')
            ->map(fn (string $domain): string => Str::lower(explode('.', $domain)[0]))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * True when a would-be tenant slug is already claimed as a live
     * sub-org's first label (case-insensitive) — i.e. creating this tenant
     * would make the leftmost-label fallback matcher ambiguous.
     */
    public static function tenantSlugCollidesWithSuborg(string $slug): bool
    {
        return in_array(Str::lower($slug), self::suborgLabelsInUse(), true);
    }

    /**
     * True when a would-be sub-org slug is reserved (matches a central host
     * label) or already used as a top-level tenant slug (case-insensitive).
     */
    public static function suborgSlugCollidesWithTenant(string $slug): bool
    {
        $slug = Str::lower($slug);

        return in_array($slug, self::RESERVED_WORDS, true)
            || Tenant::query()->whereRaw('LOWER(slug) = ?', [$slug])->exists();
    }
}
