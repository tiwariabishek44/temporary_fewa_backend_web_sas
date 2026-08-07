<?php

namespace App\Support\SubOrgs;

/**
 * Sub-Organizations SP1 Phase A (Task 5): the per-item override layer on top
 * of BelongsToSubOrg's owner-level (module policy) scope. `use` this trait
 * alongside BelongsToSubOrg on any content model that needs row-level
 * sharing control.
 *
 * Adds two columns (model must migrate them):
 *  - `share_scope` (string) -- one of the SHARE_SCOPE_* constants below.
 *  - `share_targets` (json, nullable) -- suborg ids the row is narrowed to,
 *    only meaningful for `master_selected` / `suborg_shared`.
 *
 * On create, defaults `share_scope` (when not already set) from
 * `current_sub_org()`: a master author (no active suborg) defaults to
 * `master_all` (broadcast); a suborg author defaults to `suborg_private`
 * (not shared with siblings) unless explicitly overridden by the caller
 * (e.g. an admin form picking `master_selected`/`suborg_shared`).
 *
 * SubOrgScope::apply() ANDs ContentSharingGate::applyItemShareScope() onto
 * the query for any model using this trait, narrowing the owner-level
 * result set by these per-row values -- see that method's docblock for the
 * exact visibility rules.
 */
trait SharesContent
{
    public const SHARE_SCOPE_MASTER_ALL = 'master_all';

    public const SHARE_SCOPE_MASTER_SELECTED = 'master_selected';

    public const SHARE_SCOPE_MASTER_ONLY = 'master_only';

    public const SHARE_SCOPE_SUBORG_PRIVATE = 'suborg_private';

    public const SHARE_SCOPE_SUBORG_SHARED = 'suborg_shared';

    public const SHARE_SCOPE_SUBMITTED_UP = 'submitted_up';

    public function initializeSharesContent(): void
    {
        $this->mergeCasts([
            'share_scope' => 'string',
            'share_targets' => 'array',
        ]);
    }

    public static function bootSharesContent(): void
    {
        static::creating(function ($model) {
            if ($model->share_scope === null) {
                $model->share_scope = current_sub_org() !== null
                    ? self::SHARE_SCOPE_SUBORG_PRIVATE
                    : self::SHARE_SCOPE_MASTER_ALL;
            }
        });
    }
}
