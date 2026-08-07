<?php

namespace App\Support\SubOrgs;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Sub-Organizations SP1 Phase A (Task 4): the single content gate's core.
 *
 * ZERO-IMPACT GUARANTEE: when current_sub_org() is null (no suborg active —
 * today's default behavior for every existing tenant), this scope adds NO
 * query constraint whatsoever. A scoped model's query is byte-for-byte
 * identical to the unscoped query. This is the non-negotiable property that
 * lets BelongsToSubOrg be attached to models without touching existing
 * (non-suborg) tenants at all.
 *
 * When a suborg IS active, visibility is delegated to ContentSharingGate
 * (the module/direction sharing-policy matrix): own rows + policy-permitted
 * sibling rows + master rows (when the module's master_to_suborg policy
 * allows it).
 */
class SubOrgScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $viewer = current_sub_org();

        $gate = app(ContentSharingGate::class);
        $scope = $gate->visibleOwnerScope($model->subOrgModuleKey(), $viewer);

        // ZERO-IMPACT: no active suborg => no constraint (identical to an unscoped query).
        if (! $scope->applies) {
            return;
        }

        $col = $model->getTable().'.sub_org_id';
        $builder->where(function (Builder $q) use ($scope, $col) {
            if ($scope->ownerIds !== []) {
                $q->whereIn($col, $scope->ownerIds);
            } else {
                $q->whereRaw('1 = 0'); // active suborg but no owner ids -> only master (below) if allowed
            }
            if ($scope->includeMaster) {
                $q->orWhereNull($col);
            }
        });

        // Task 5: per-item share_scope narrowing, ANDed alongside the
        // owner-level filter above -- only for models that opt in via
        // SharesContent (declare share_scope/share_targets columns). $viewer
        // is guaranteed non-null here: visibleOwnerScope() only returns
        // applies=true when it was given a non-null viewer.
        if (in_array(SharesContent::class, class_uses_recursive($model), true)) {
            $gate->applyItemShareScope($builder, $model->getTable(), $viewer);
        }
    }
}
