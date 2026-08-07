<?php

namespace App\Support\SubOrgs;

use App\Models\SubOrg;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Task 8 (Sub-Organizations P0): attach this trait to any tenant-DB model
 * that should be partitioned by sub-organization. Adds the SubOrgScope
 * global scope (zero-impact when no suborg is active — see SubOrgScope
 * docblock) and stamps sub_org_id on create from current_sub_org() when the
 * model didn't already set one explicitly.
 */
trait BelongsToSubOrg
{
    public static function bootBelongsToSubOrg(): void
    {
        static::addGlobalScope(new SubOrgScope);

        // Stamp the owning suborg on create when one is active and not explicitly set.
        //
        // SECURITY: sub_org_id is boot-stamped here from current_sub_org();
        // it must NEVER be accepted from request input. Although it remains
        // in each model's $fillable (test/factory/seeder rows mass-assign it
        // to build owned fixtures), admin/API write paths must build their
        // create/update payloads from validated fields only and never fold a
        // request-supplied sub_org_id in -- otherwise a client could author a
        // row into another suborg. The master forms set share_scope/
        // share_targets from the validated payload but leave sub_org_id to
        // this hook.
        static::creating(function ($model) {
            if ($model->sub_org_id === null && ($current = current_sub_org()) !== null) {
                $model->sub_org_id = $current->id;
            }
        });
    }

    public function subOrg(): BelongsTo
    {
        return $this->belongsTo(SubOrg::class, 'sub_org_id');
    }

    /**
     * The ContentSharingGate module key for this model, used to resolve the
     * per-module sharing policy (master_to_suborg / suborg_to_suborg /
     * suborg_to_master). Consumers set `protected string $subOrgModule =
     * '<module>';` (e.g. 'news'); falls back to 'default' (which resolves to
     * the fail-closed 'deny' policy default) when unset.
     */
    public function subOrgModuleKey(): string
    {
        return $this->subOrgModule ?? 'default';
    }

    // Escape hatch for master admin cross-suborg reads (P1 admin UI uses this).
    public function scopeWithoutSubOrgScope($query)
    {
        return $query->withoutGlobalScope(SubOrgScope::class);
    }
}
