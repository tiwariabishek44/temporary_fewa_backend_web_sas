<?php

namespace App\Support\Membership;

use App\Models\File;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\Tenant;
use App\Models\User;

/**
 * One-time backfill: stamp Member::profile_photo_file_id for EXISTING
 * Rolpali admin-created members whose applicant photo was already captured
 * at admin-manual-add time (a `file` registration-field answer on their
 * MembershipRequest.custom_field_values) but never copied onto the member
 * profile, because AdminOnboardService::onboard() did not call the
 * copy-photo step before this fix shipped (see ProfilePhotoCopier +
 * AdminPhotoCopySetting).
 *
 * Scoped to Rolpali only (mirrors AdminPhotoCopySetting::isRolpali() /
 * GuestCtaDefault::isRolpali() / RolpaliContactFieldRemoval::isRolpali()) —
 * confirmed via a read-only production DB check (2026-07-15) to be the ONE
 * tenant with both the maps_to=profile_photo field configured AND existing
 * admin-created members missing the copy.
 *
 * Fails closed on ambiguity, same conservative posture as
 * 2026_07_14_100000_backfill_owner_user_id_on_profile_photo_files:
 *   - a member with MORE THAN ONE distinct candidate photo across their
 *     membership_requests rows is left untouched (can't tell which is right);
 *   - a candidate file that is NOT owned by the admin-manual-add path
 *     (owner_user_id must be null — see ProfilePhotoCopier's C1 semantics for
 *     this path) is rejected;
 *   - a candidate file already claimed by ANOTHER member's or ANY user's
 *     profile_photo_file_id is rejected (contested ownership);
 *   - a member whose profile_photo_file_id is already non-null is never
 *     touched (filtered out of the candidate query entirely, and re-checked
 *     immediately before writing).
 */
class AdminPhotoBackfill
{
    /**
     * @return int Number of members whose profile_photo_file_id was set.
     */
    public static function backfillForTenant(?Tenant $tenant): int
    {
        if (! AdminPhotoCopySetting::isRolpali($tenant)) {
            return 0;
        }

        $changed = 0;

        Member::query()
            ->where('account_source', Member::ACCOUNT_SOURCE_ADMIN_MANUAL)
            ->whereNull('profile_photo_file_id')
            ->whereNotNull('user_id')
            ->get()
            ->each(function (Member $member) use (&$changed): void {
                $fileId = static::resolveUnambiguousCandidate($member);

                if ($fileId === null) {
                    return;
                }

                // Re-check immediately before writing: never clobber a value
                // another process set between the query above and now.
                if ($member->fresh()->profile_photo_file_id !== null) {
                    return;
                }

                $member->forceFill(['profile_photo_file_id' => $fileId])->save();
                $changed++;
            });

        return $changed;
    }

    /**
     * Resolve the SOLE candidate photo file id for a member, or null when the
     * candidate set is empty, contested, or fails an ownership/claim check.
     */
    private static function resolveUnambiguousCandidate(Member $member): ?int
    {
        $candidates = MembershipRequest::query()
            ->where('user_id', $member->user_id)
            ->get()
            ->map(fn (MembershipRequest $request) => ProfilePhotoCopier::resolveCandidateFileId($request))
            ->filter()
            ->unique()
            ->values();

        if ($candidates->count() !== 1) {
            return null; // none, or disagreeing candidates across requests — fail closed
        }

        $fileId = (int) $candidates->first();

        // Admin manual-add ownership: the file must be admin-uploaded-on-behalf
        // (owner_user_id null) — same C1 semantics ProfilePhotoCopier enforces
        // at copy time for this path.
        if (! File::query()->whereKey($fileId)->where('owner_user_id', null)->exists()) {
            return null;
        }

        // Contested ownership: another member or a DIFFERENT user's account
        // already claims this file (the member's own user row is excluded —
        // that would be the same identity, not a genuine conflict).
        $claimedByAnotherMember = Member::query()
            ->where('profile_photo_file_id', $fileId)
            ->where('id', '!=', $member->id)
            ->exists();

        $claimedByAnotherUser = User::query()
            ->where('profile_photo_file_id', $fileId)
            ->where('id', '!=', $member->user_id)
            ->exists();

        if ($claimedByAnotherMember || $claimedByAnotherUser) {
            return null;
        }

        return $fileId;
    }
}
