<?php

namespace App\Support\Membership;

use App\Models\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Re-file a source form-upload (collection `form-uploads`) into a private
 * collection the membership review pipeline recognizes. Physically COPIES the
 * source bytes to a NEW unique path under `uploads/{collection}/` (the prefix
 * the private-file authorizer dispatches on, PrivateFileDownloadController) and
 * creates a NEW File row pointing at that copy. We cannot reuse the source
 * path: `files.path` is UNIQUE and the form-upload `form-uploads/` prefix is
 * admin-only (not request/photo aware). The original form-upload row + its
 * bytes are never mutated.
 *
 * Collections: 'payment_slip' (slip → request) and 'profile_photo' (photo →
 * user) — both have explicit branches in the private-file authorizer.
 *
 * The re-filed row is stamped with `owner_user_id` = the applicant. This is
 * REQUIRED for photos: the private-file authorizer resolves a profile_photo's
 * owner from `files.owner_user_id` ONLY (no claim fallback — the claim columns
 * are attacker-writable), so a null-owner imported photo would fail closed and
 * neither the applicant nor a reviewer could view it. Stamping it here is the
 * same rule the web/API upload paths already follow.
 *
 * Extracted verbatim from FormSubmissionMembershipImporter::reFile() so BOTH
 * the one-time Rolpali importer and the per-form auto-router share one
 * implementation of the private-file contract (they must never disagree on
 * where re-filed bytes live or who owns them).
 */
class FormUploadReFiler
{
    /**
     * The ONLY source collection a re-file may read. A submission answer is an
     * attacker-supplied integer, so without this a mapped file target could name
     * ANY files.id (a victim's profile photo, a payment slip, a member document)
     * and this helper would copy its bytes into a reviewer-visible collection —
     * a private-file IDOR. Refusing anything but a genuine `form-uploads` row
     * (the collection FormSubmissionService writes public uploads to) closes that
     * regardless of caller. Both callers (Rolpali importer + the per-form router)
     * only ever re-file genuine form uploads, so this never rejects a legit file.
     */
    public const SOURCE_COLLECTION = 'form-uploads';

    public static function reFile(mixed $fileId, string $collection, ?int $ownerUserId = null): ?File
    {
        if (empty($fileId)) {
            return null;
        }

        $src = File::query()->find((int) $fileId);
        if (! $src) {
            return null;
        }

        // Provenance gate (defense in depth): only ever re-file a genuine public
        // form upload. Never a file from another collection an attacker referenced
        // by id through a mapped answer.
        if ($src->collection !== self::SOURCE_COLLECTION) {
            Log::warning('Form re-file refused: source file is not a form upload.', [
                'source_file_id' => $src->id,
                'source_collection' => $src->collection,
                'requested_collection' => $collection,
            ]);

            return null;
        }

        $disk = $src->disk ?: 'private';
        $ext = pathinfo((string) $src->path, PATHINFO_EXTENSION);
        $newPath = 'uploads/'.$collection.'/'.(string) Str::uuid().($ext !== '' ? '.'.$ext : '');

        // Duplicate the underlying bytes when the source still exists on disk.
        // A missing source object is tolerated (the row is still re-filed so the
        // request/photo reference resolves) — logged-and-continue, never aborts.
        // The WARN makes a broken slip/photo auditable after a run.
        $storage = Storage::disk($disk);
        if ($storage->exists($src->path)) {
            $stream = $storage->readStream($src->path);
            if ($stream !== null) {
                $storage->writeStream($newPath, $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        } else {
            Log::warning('Form re-file: source bytes missing on disk; re-filed row will have no content.', [
                'source_file_id' => $src->id,
                'source_path' => $src->path,
                'collection' => $collection,
            ]);
        }

        return File::query()->create([
            'disk' => $disk,
            'path' => $newPath,
            'original_name' => $src->original_name,
            'mime_type' => $src->mime_type,
            'size' => $src->size,
            'scope' => 'private',
            'collection' => $collection,
            'meta_json' => $src->meta_json,
            // The end user this belongs to. Authoritative ownership for the
            // files.private authorizer (fail-closed on null for profile_photo).
            'owner_user_id' => $ownerUserId,
        ]);
    }
}
