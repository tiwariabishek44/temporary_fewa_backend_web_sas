<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill `files.owner_user_id` for existing profile-photo uploads.
 *
 * The exact sibling of 2026_07_14_090000 (…_profile_banner_files), for photos.
 *
 * Background: profile photos are referenced by TWO attacker-writable columns —
 * `members.profile_photo_file_id` (approved members) and
 * `users.profile_photo_file_id` (applicants / imported leads without a member
 * row). `PATCH /api/v1/me/profile` validates a submitted `profile_photo_file_id`
 * as nothing more than `exists:files,id` + `scope === 'private'`, so a caller can
 * point their own column at a file they never uploaded. The download authorizer
 * (PrivateFileDownloadController) therefore MUST resolve ownership from the
 * authoritative `files.owner_user_id` and never from "which row references this
 * id". Every photo uploaded before that column was stamped is null-owner and
 * would fail closed; this stamps the genuine owner onto the unambiguous ones so
 * the rightful owner keeps access.
 *
 * The genuine owner of a file id is the DISTINCT user resolved from either
 * column (a member's owner is `members.user_id`; a user's is `users.id`). Only
 * files with EXACTLY ONE distinct owner are stamped — an unambiguous, genuine
 * owner. Zero claimants (orphaned) or 2+ distinct claimants (contested) are left
 * null so they keep failing closed rather than having a guess baked in. Never
 * touches an already-stamped row (idempotent), and only rows in the
 * `profile_photo` collection.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Candidate (file_id, owner) claims from BOTH referencing columns.
        // UNION (not UNION ALL) dedups identical (fid, owner) pairs so that a
        // member row and the SAME user row pointing at one file count as one
        // owner, not two.
        $memberClaims = DB::table('members')
            ->select('profile_photo_file_id as fid', 'user_id as owner')
            ->whereNotNull('profile_photo_file_id')
            ->whereNotNull('user_id');

        $claims = DB::table('users')
            ->select('profile_photo_file_id as fid', 'id as owner')
            ->whereNotNull('profile_photo_file_id')
            ->union($memberClaims);

        // Files claimed by exactly one distinct user — the genuine owner.
        $soleOwners = DB::query()
            ->fromSub($claims, 'claims')
            ->select('fid', DB::raw('MIN(owner) AS owner_user_id'))
            ->groupBy('fid')
            ->havingRaw('COUNT(DISTINCT owner) = 1')
            ->pluck('owner_user_id', 'fid');

        foreach ($soleOwners->chunk(500) as $chunk) {
            foreach ($chunk as $fileId => $ownerUserId) {
                DB::table('files')
                    ->where('id', $fileId)
                    ->where('collection', 'profile_photo')
                    ->whereNull('owner_user_id')
                    ->update(['owner_user_id' => $ownerUserId]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: once stamped, an owner_user_id on a
        // profile-photo file is indistinguishable from one written at upload time
        // by the (fixed) upload paths, so blanking them on rollback would destroy
        // ownership for photos uploaded after this migration ran and re-open the
        // claimable-ownership gap. Rolling back the SCHEMA is still handled by
        // 2026_06_28_120000_add_owner_user_id_to_files_table::down().
    }
};
