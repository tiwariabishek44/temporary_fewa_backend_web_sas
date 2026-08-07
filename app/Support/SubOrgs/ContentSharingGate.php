<?php

namespace App\Support\SubOrgs;

use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use Illuminate\Database\Eloquent\Builder;

class ContentSharingGate
{
    /**
     * Which content owners are visible to $viewer for $module.
     * Owner (module-policy) level only -- see applyItemShareScope() for the
     * per-item `share_scope` narrowing layered on top (Task 5).
     */
    public function visibleOwnerScope(string $module, ?SubOrg $viewer): OwnerScope
    {
        if ($viewer === null) {
            return OwnerScope::noScope(); // master context / no active suborg -> no scoping
        }

        $ownerIds = [$viewer->id]; // always sees its own

        if (SubOrgSharingPolicy::mode($module, 'suborg_to_suborg') === 'allow') {
            // Task 5: a suspended sibling's content must never surface to
            // others, even when the module's S->S policy is allow.
            $siblings = SubOrg::query()
                ->where('id', '!=', $viewer->id)
                ->where('status', SubOrg::STATUS_ACTIVE)
                ->pluck('id')->all();
            $ownerIds = array_merge($ownerIds, $siblings);
        }

        $includeMaster = SubOrgSharingPolicy::mode($module, 'master_to_suborg') !== 'deny';

        return new OwnerScope(applies: true, includeMaster: $includeMaster, ownerIds: array_values(array_unique($ownerIds)));
    }

    /**
     * Task 5: per-item `share_scope` narrowing, ANDed onto $query alongside
     * the owner-level filter built from visibleOwnerScope(). Only narrows
     * rows NOT owned by $viewer -- the viewer's own rows are always visible
     * regardless of their share_scope (an owner always sees their own
     * content, whatever it's shared as).
     *
     *  - Master rows (sub_org_id NULL, already included in the owner-level
     *    filter when master_to_suborg != deny): visible unless share_scope
     *    is `master_only`; `master_selected` narrows to the suborg ids
     *    listed in `share_targets`; `master_all` (or no share_scope, e.g. a
     *    row written before this trait existed) stays broadcast to every
     *    suborg the owner-level filter already lets through.
     *  - Sibling rows (sub_org_id = another suborg, already included in
     *    ownerIds because suborg_to_suborg=allow): visible ONLY when
     *    share_scope=`suborg_shared` AND $viewer is listed in
     *    `share_targets` -- `suborg_private` (the default) and anything
     *    else (e.g. `submitted_up`, which is for suborg->master visibility,
     *    not suborg->suborg) stay hidden from siblings even though the
     *    module-level policy allows it.
     *
     * Uses the literal `share_scope` string values (not
     * SharesContent::SHARE_SCOPE_* constants): PHP forbids referencing a
     * trait constant via the trait name from outside the trait -- constants
     * declared on a trait only resolve through a class that `use`s it. The
     * trait's constants remain the source of truth consumers (forms, seed
     * data) should reference; these literals must stay in sync with them.
     */
    public function applyItemShareScope(Builder $query, string $table, SubOrg $viewer): void
    {
        $subOrgCol = "{$table}.sub_org_id";
        $shareScopeCol = "{$table}.share_scope";
        $shareTargetsCol = "{$table}.share_targets";

        $query->where(function (Builder $q) use ($subOrgCol, $shareScopeCol, $shareTargetsCol, $viewer) {
            // Own rows always pass -- share_scope never narrows your own content.
            $q->where($subOrgCol, $viewer->id);

            // Master rows: master_all/unset visible, master_selected visible
            // only to listed targets, master_only never visible to a suborg.
            $q->orWhere(function (Builder $mq) use ($subOrgCol, $shareScopeCol, $shareTargetsCol, $viewer) {
                $mq->whereNull($subOrgCol)
                    ->where(function (Builder $sq) use ($shareScopeCol, $shareTargetsCol, $viewer) {
                        $sq->whereNull($shareScopeCol)
                            ->orWhere($shareScopeCol, 'master_all')
                            ->orWhere(function (Builder $tq) use ($shareScopeCol, $shareTargetsCol, $viewer) {
                                $tq->where($shareScopeCol, 'master_selected')
                                    ->whereJsonContains($shareTargetsCol, $viewer->id);
                            });
                    });
            });

            // Sibling rows: only suborg_shared with viewer listed as a target.
            $q->orWhere(function (Builder $sq) use ($subOrgCol, $shareScopeCol, $shareTargetsCol, $viewer) {
                $sq->whereNotNull($subOrgCol)
                    ->where($subOrgCol, '!=', $viewer->id)
                    ->where($shareScopeCol, 'suborg_shared')
                    ->whereJsonContains($shareTargetsCol, $viewer->id);
            });
        });
    }
}
