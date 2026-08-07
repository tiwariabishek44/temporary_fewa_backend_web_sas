<?php

namespace App\Observers;

use App\Exceptions\SubOrgLimitExceededException;
use App\Models\Domain;
use App\Models\SubOrg;

/**
 * Task 10 (Sub-Organizations P0): enforces the central `tenants.max_suborgs`
 * cap (Task 4) at suborg-create, mirroring how TenantStorageObserver enforces
 * the storage quota.
 *
 * Counts via the model's default query (SoftDeletingScope applied, so
 * trashed rows are excluded) since a soft-deleted sub-organization frees its
 * slot against the cap. `SubOrg` carries no other global scope — the
 * SubOrgScope/BelongsToSubOrg trait from Task 8 applies to models that
 * *reference* a suborg via `sub_org_id`, not to `SubOrg` itself.
 *
 * Task D8 (Sub-Orgs Phase D plan, docs/superpowers/plans/2026-07-06-suborgs-
 * phaseD-nested-host.md §4): `created()`/`deleted()` keep the CENTRAL
 * `domains` table as the authoritative, always-complete index of every live,
 * routable sub-org host. Both the Phase D nested-host resolver (IdentifySubOrg)
 * and `ReservedLabelGuard` (D5) depend on this being complete without any
 * manual operator step.
 */
class SubOrgObserver
{
    public function creating(SubOrg $subOrg): void
    {
        $cap = (int) (tenant()?->max_suborgs ?? 0);
        $existing = SubOrg::count();

        if ($existing >= $cap) {
            throw new SubOrgLimitExceededException(
                "Sub-organization limit reached ({$existing}/{$cap}). Ask the platform admin to raise max_suborgs."
            );
        }
    }

    /**
     * Registers the nested host `<suborg-slug>.<tenant-slug>.<app.domain>` as
     * a full-host central `domains` row the moment a sub-org is created.
     * `tenant_id`/`domain` target the CENTRAL connection (stancl's `Domain`
     * model), even though this observer fires while a TENANT connection is
     * active (SubOrg lives in the tenant DB) — the two writes land in their
     * respective databases regardless of which is the "default" connection
     * at the time.
     *
     * `is_primary` MUST stay false — `RedirectToCanonicalDomain` only ever
     * treats `is_primary` rows as canonical, so a nested host must never be
     * eligible to become the tenant's canonical URL.
     *
     * `ssl_status` is set `active` now (rather than `pending`) because Phase D
     * has no TLS story yet for nested hosts (Phase E adds the wildcard cert);
     * marking it `pending` would make `ListPendingTlsDomainsCommand`'s HTTP-01
     * poller (a *custom-domain* pipeline) pick up a host it can never verify.
     * See plan §2.5/§4.
     */
    public function created(SubOrg $subOrg): void
    {
        $tenant = tenant();

        // Defensive only: sub_orgs is a tenant-DB table, so in real usage a
        // SubOrg is never created outside an active tenant context.
        if ($tenant === null) {
            return;
        }

        $base = (string) config('app.domain');

        // Phase E review fix I-2 (defensive/belt+suspenders): TenantForm now
        // lowercases + rejects non-DNS-safe characters at save time, but a
        // legacy tenant row can still carry an uppercase `slug` (created
        // before that fix, or written directly to the DB). strtolower() it
        // here too so the host is always a valid lowercase DNS label — the
        // wildcard-TLS provisioner (deploy/custom-domain/
        // provision-suborg-wildcard-tls.sh) requires exactly that.
        Domain::create([
            'tenant_id' => $tenant->getTenantKey(),
            'domain' => "{$subOrg->slug}.".strtolower((string) $tenant->slug).".{$base}",
            'sub_org_id' => $subOrg->id,
            'is_primary' => false,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    /**
     * Frees the host the moment a sub-org is deleted — soft-deleted or hard
     * -deleted. `SubOrg` uses SoftDeletes, whose `delete()` fires this same
     * `deleted` model event (it does not bypass it), so this one hook covers
     * both `$subOrg->delete()` and `$subOrg->forceDelete()` (the latter also
     * fires `deleted` from inside its own `delete()` call before it fires
     * `forceDeleted`). Without this, a soft-deleted sub-org's label would
     * stay "in use" forever as far as `ReservedLabelGuard` and the nested-host
     * resolver are concerned, even though the sub-org itself is gone from
     * every default (non-trashed) query.
     */
    public function deleted(SubOrg $subOrg): void
    {
        $tenant = tenant();

        if ($tenant === null) {
            return;
        }

        Domain::query()
            ->where('tenant_id', $tenant->getTenantKey())
            ->where('sub_org_id', $subOrg->id)
            ->delete();
    }
}
