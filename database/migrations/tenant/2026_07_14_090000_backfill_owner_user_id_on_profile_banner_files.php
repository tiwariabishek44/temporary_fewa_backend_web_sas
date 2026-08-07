<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill `files.owner_user_id` for existing profile-banner uploads.
 *
 * Background: the two web banner upload paths (App\Livewire\User\Profile\Form
 * and App\Livewire\Admin\Membership\MemberForm) hand-rolled their File::create()
 * and never stamped `owner_user_id`, so EVERY banner uploaded before this change
 * has a null owner. The files.private authorization branch
 * (PrivateFileDownloadController::profileBannerOwnerId) treats `owner_user_id`
 * as the authoritative owner precisely because the alternative signal — "which
 * user row references this file id" — is attacker-writable: PATCH
 * /api/v1/me/profile validates `profile_banner_file_id` as nothing more than
 * `exists:files,id` + `scope === 'private'`, so a caller can claim a file they
 * never uploaded.
 *
 * This stamps the genuine owner onto those legacy rows from
 * `users.profile_banner_file_id` while that mapping is still unambiguous, so the
 * download branch can rely on the authoritative column instead of the claimable
 * fallback. Only rows that are (a) collection `profile_banner`, (b) currently
 * null-owner, and (c) referenced by EXACTLY ONE user are touched — an already
 * ambiguous row is left null so it keeps failing closed rather than having a
 * guess baked into it.
 *
 * Idempotent: re-running is a no-op once the rows carry an owner.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Files claimed by exactly one user — the unambiguous, genuine owner.
        $soleClaims = DB::table('users')
            ->select('profile_banner_file_id', DB::raw('MIN(id) AS owner_user_id'))
            ->whereNotNull('profile_banner_file_id')
            ->groupBy('profile_banner_file_id')
            ->havingRaw('COUNT(*) = 1')
            ->pluck('owner_user_id', 'profile_banner_file_id');

        foreach ($soleClaims->chunk(500) as $chunk) {
            foreach ($chunk as $fileId => $ownerUserId) {
                DB::table('files')
                    ->where('id', $fileId)
                    ->where('collection', 'profile_banner')
                    ->whereNull('owner_user_id')
                    ->update(['owner_user_id' => $ownerUserId]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: once stamped, an owner_user_id on a
        // profile-banner file is indistinguishable from one written at upload
        // time by the (fixed) upload paths, so blanking them on rollback would
        // destroy ownership for banners uploaded after this migration ran and
        // re-open the claimable-ownership gap. Rolling back the SCHEMA is still
        // handled by 2026_06_28_120000_add_owner_user_id_to_files_table::down().
    }
};
