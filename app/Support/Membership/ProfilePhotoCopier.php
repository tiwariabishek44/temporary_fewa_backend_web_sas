<?php

namespace App\Support\Membership;

use App\Models\File;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\RegistrationField;

/**
 * Shared "copy the applicant's uploaded photo onto the member profile" step,
 * used by BOTH membership-creation doors:
 *   - the public applicant path (MembershipOnboardingService::handle(), which
 *     always runs this step for every onboarded member), and
 *   - the admin manual-add path (AdminOnboardService::onboard(), which runs it
 *     ONLY when App\Support\Membership\AdminPhotoCopySetting::isEnabled() is
 *     true for the tenant — see that class).
 *
 * The photo is whichever active `file` registration field for the request's
 * membership type carries options.maps_to = 'profile_photo' — a tenant
 * marker, NOT a hardcoded field code, so a tenant may name the field as they
 * like. The stored answer is a files.id (read from the request's
 * custom_field_values JSON mirror, which BOTH creation paths populate the same
 * way — see AdminOnboardService::onboard()'s `'custom_field_values' =>
 * $fieldValues`).
 *
 * Ownership (C1 IDOR defense-in-depth, mirrors RegistrationFieldService::
 * ownedFileRule() exactly so upload-time validation and this copy step never
 * disagree on what "the applicant's own file" means for a given path):
 *   - public/self-service path: pass the applicant's users.id — the file's
 *     owner_user_id must equal it.
 *   - admin manual-add path: pass null — FileUploader stamps owner_user_id
 *     null on admin-uploaded-on-behalf files (no `web`-guard session at
 *     upload time), so the file's owner_user_id must be null.
 *
 * We only set member->profile_photo_file_id when:
 *   - a mapped photo field exists and has a non-empty answer,
 *   - the referenced files row exists and matches $expectedOwnerUserId,
 *   - the member does NOT already have a profile photo (copy-once — a
 *     member's own later choice, or an idempotent re-run, is never clobbered).
 */
class ProfilePhotoCopier
{
    /**
     * @return bool Whether a copy was actually performed.
     */
    public static function copy(MembershipRequest $request, Member $member, ?int $expectedOwnerUserId): bool
    {
        if ($member->profile_photo_file_id !== null) {
            return false;
        }

        $fileId = static::resolveCandidateFileId($request);

        if ($fileId === null) {
            return false;
        }

        // Defense in depth: only copy a file whose owner matches what this
        // creation path expects (see class docblock). This makes the copy
        // self-protecting regardless of future callers, even though every
        // current write path enforces ownership upstream.
        if (! File::query()->whereKey($fileId)->where('owner_user_id', $expectedOwnerUserId)->exists()) {
            return false;
        }

        $member->forceFill(['profile_photo_file_id' => $fileId])->save();

        return true;
    }

    /**
     * Resolve the files.id referenced by the request's maps_to=profile_photo
     * field answer, WITHOUT applying any ownership or copy-once gating.
     *
     * Used by copy() above, and by App\Support\Membership\AdminPhotoBackfill,
     * which applies its own, additional ambiguity checks (single distinct
     * candidate across a member's requests, no contested claim) before
     * trusting the id this returns — a single source of truth for "which
     * field/answer is the photo" keeps the runtime copy and the backfill from
     * ever disagreeing on that question.
     */
    public static function resolveCandidateFileId(MembershipRequest $request): ?int
    {
        $photoFieldCode = RegistrationField::query()
            ->where('field_type', RegistrationField::TYPE_FILE)
            ->where('is_active', true)
            ->whereJsonContains('for_membership_type_ids', (int) $request->membership_type_id)
            ->whereJsonContains('options->maps_to', 'profile_photo')
            ->orderBy('order_index')
            ->value('code');

        if ($photoFieldCode === null) {
            return null;
        }

        $values = $request->custom_field_values ?? [];
        $answer = $values[$photoFieldCode] ?? null;

        // A single-upload photo field stores one id; if a tenant mis-configured it
        // as multiple, take the first id so we still resolve a usable photo.
        if (is_array($answer)) {
            $answer = $answer[0] ?? null;
        }

        $fileId = (int) $answer;

        return $fileId > 0 ? $fileId : null;
    }
}
