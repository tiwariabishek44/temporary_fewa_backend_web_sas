<?php

namespace App\Actions\Account;

use App\Models\BusinessListing;
use App\Models\ChatMessage;
use App\Models\ChatMessageReport;
use App\Models\DeviceToken;
use App\Models\File;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\FrDonation;
use App\Models\FrPayment;
use App\Models\Loan;
use App\Models\LoginActivity;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipRequestFieldValue;
use App\Models\NcdaBusinessListing;
use App\Models\Professional;
use App\Models\RecallReport;
use App\Models\SmsBatchRecipient;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Services\Auth\RefreshTokenService;
use App\Services\BusinessDirectory\ListingService;
use App\Services\NcdaBusinessDirectory\ListingService as NcdaListingService;
use App\Support\Forms\FieldType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Anonymize a user for an account-removal / in-app account-deletion request
 * (AC-ACC-1, Apple Guideline 5.1.1(v) / Google Play data-deletion). Policy =
 * ANONYMIZE: revoke auth so the account can no longer log in, scrub ALL
 * personally-identifiable data across every user-linked table, delete uploaded
 * ID / document / photo blobs so the user can no longer be identified, while
 * RETAINING de-identified financial records (invoices / payments / donation
 * amounts) for legal / accounting.
 *
 * This is the single source of truth for the policy: both the admin
 * RemovalRequest flow (App\Livewire\Admin\Cms\RemovalRequestTable) and the
 * self-service DELETE /api/v1/me/account endpoint run THIS action.
 *
 * Why every table is hand-scrubbed: `User` uses SoftDeletes, so `$user->delete()`
 * is a SOFT delete — NO `cascadeOnDelete`/`nullOnDelete` FK ever fires. Every
 * table keyed to users.id therefore survives untouched unless we scrub it here.
 *
 * Transaction + blob safety: all DB mutations run inside ONE transaction scoped
 * strictly to $user->id. Disk-blob deletes are NOT done inside the transaction —
 * we collect every (disk, path) pair while resolving the graph, then delete the
 * blobs only AFTER the transaction commits, so a rollback can never orphan a
 * blob whose row still exists. Idempotent: re-running on an already-anonymized
 * user is a no-op (rows are gone / already tombstoned).
 */
class AnonymizeUserAction
{
    /**
     * Disk-blob (disk, path) pairs to delete after the transaction commits.
     *
     * @var array<int, array{disk: string, path: string}>
     */
    private array $blobsToDelete = [];

    /**
     * Business-listing ids to delete (via ListingService) after commit.
     *
     * @var array<int, int>
     */
    private array $listingIdsToDelete = [];

    /**
     * NCDA business-listing ids to delete (via NcdaListingService) after
     * commit. Mirrors $listingIdsToDelete — the generic BusinessListing path
     * previously ignored NcdaBusinessListing entirely, leaving NCDA listings
     * (and any availability submissions sourced from them) behind after an
     * account was anonymized.
     *
     * @var array<int, int>
     */
    private array $ncdaListingIdsToDelete = [];

    public function __invoke(User $user, ?string $reason = null): void
    {
        $this->blobsToDelete = [];
        $this->listingIdsToDelete = [];
        $this->ncdaListingIdsToDelete = [];

        DB::transaction(function () use ($user, $reason): void {
            // 1) Resolve + delete the user's uploaded file blobs and the rows that
            //    point at them (queue disk blobs for post-commit deletion).
            $this->scrubUploadedFilesAndDocuments($user);

            // 2) Revoke auth so login is impossible: drop every Sanctum token and
            //    replace the password with a fresh random unusable hash. Combined
            //    with the email tombstone, neither an already-issued bearer token
            //    nor the old password can authenticate the account again.
            $user->tokens()->delete();

            //    Also revoke every refresh-token family so no stored refresh
            //    token can mint a new access token for the anonymized account.
            app(RefreshTokenService::class)->revokeAllForUser($user);

            $user->forceFill([
                'password' => Hash::make(Str::random(64)),
                'remember_token' => null,

                'name' => 'Account User',
                // phone is nullable + unique → nulling frees the number for
                // re-registration (the whole point of "free the number").
                'phone' => null,
                'phone_verified_at' => null,
                // email is nullable + unique (relaxed from NOT NULL when admin
                // member-create made email optional). We still tombstone rather
                // than null it: a distinct per-id value frees the old address for
                // reuse AND leaves a de-identified audit marker on the row.
                'email' => "deleted+{$user->id}@removed.local",
                'email_verified_at' => null,
                // Remaining PII.
                'avatar_url' => null,
                'profile_photo_path' => null,
                'profile_photo_file_id' => null,
                'profile_banner_path' => null,
                'profile_banner_file_id' => null,
                'pan_number_en' => null,
                'pan_number_ne' => null,
                'google_id' => null,
                // Audit + deactivation.
                'deletion_requested_at' => now(),
                'deletion_reason' => $reason,
                'is_active' => false,
                'is_member' => false,
            ])->save();

            // 3) De-list the person from the public members directory and null the
            //    member-level public PII (uploaded photo). Membership/term/payment
            //    history is preserved — we do NOT delete the row or flip is_active.
            Member::query()
                ->where('user_id', $user->id)
                ->update([
                    'is_public' => false,
                    'profile_photo_path' => null,
                    'profile_photo_file_id' => null,
                ]);

            // 4) Scrub the membership_request PII snapshot in place. name/phone/
            //    email are NOT NULL columns → tombstone them; the nullable PII
            //    columns are nulled. custom_field_values is the free-text answer
            //    blob (it can hold an address, a citizenship number, anything the
            //    tenant asks for) so it is wiped wholesale. Keep the row as a
            //    de-identified audit trail.
            MembershipRequest::query()
                ->where('user_id', $user->id)
                ->update([
                    'name' => 'Account User',
                    'phone' => "deleted+{$user->id}",
                    'email' => "deleted+{$user->id}@removed.local",
                    'pan_number_en' => null,
                    'pan_number_ne' => null,
                    'custom_field_values' => null,
                ]);

            // 4b) The normalized twin of custom_field_values. Wiping only the JSON
            //     blob would leave every answer still readable here — and this is
            //     where the migrated `temporary_address` custom field now lives,
            //     i.e. exactly the PII that used to sit in the dropped
            //     membership_requests.user_address column.
            MembershipRequestFieldValue::query()
                ->whereIn('membership_request_id', MembershipRequest::query()
                    ->where('user_id', $user->id)
                    ->select('id'))
                ->update(['value' => null]);

            // 5) Redact the user's authored chat messages: tombstone the free-text
            //    body and null authorship + attachment, while keeping the row so
            //    group threads keep continuity. Other users' messages untouched.
            ChatMessage::query()
                ->where('sender_user_id', $user->id)
                ->update([
                    'body' => __('chat.messages.author_deleted'),
                    'sender_user_id' => null,
                    'attachment_file_id' => null,
                ]);

            // 6) Chat reports: the user's OWN reports carry their free-text reason
            //    PII and reporter_user_id is NOT NULL (can't be nulled), so
            //    hard-delete them outright — they are the user's authored content.
            //    Reports where the user is only the REPORTED party keep their
            //    reason but have the nullable reported_user_id nulled so the user
            //    can no longer be identified.
            ChatMessageReport::query()
                ->where('reporter_user_id', $user->id)
                ->delete();
            ChatMessageReport::query()
                ->where('reported_user_id', $user->id)
                ->update(['reported_user_id' => null]);

            // 7) Support tickets + messages: redact the user's authored message
            //    bodies + null attachment + sender, then tombstone the ticket
            //    subject (the free-text PII). support_tickets.user_id is NOT NULL,
            //    so it stays pinned to the now-scrubbed user row (no PII leak — the
            //    user row itself carries no identifying data after this action).
            SupportTicketMessage::query()
                ->where('sender_user_id', $user->id)
                ->update([
                    'body' => __('chat.messages.author_deleted'),
                    'sender_user_id' => null,
                    'attachment_file_id' => null,
                ]);
            SupportTicket::query()
                ->where('user_id', $user->id)
                ->update(['subject' => 'Account User']);

            // 8) Recall reports (user_id FK is RESTRICT + NOT NULL — can't null or
            //    delete the user out from under it): tombstone the NOT NULL PII
            //    columns, null the nullable ones + ip_address. user_id stays
            //    pinned to the now-scrubbed user row (no PII leak). Quantities/
            //    batch stay as a de-identified pharmacovigilance record.
            RecallReport::query()
                ->where('user_id', $user->id)
                ->update([
                    'pharmacy_name' => 'Account User',
                    'address' => 'Removed',
                    'contact_no' => "deleted+{$user->id}",
                    'email' => "deleted+{$user->id}@removed.local",
                    'contact_person_name' => null,
                    'remarks' => null,
                    'ip_address' => null,
                ]);

            // 9) Fundraiser donations: null the donor PII + message, force
            //    anonymous, unpin the user — keep amount/reference as a
            //    de-identified financial record.
            FrDonation::query()
                ->where('user_id', $user->id)
                ->update([
                    'donor_name' => null,
                    'donor_email' => null,
                    'donor_phone' => null,
                    'message' => null,
                    'is_anonymous' => true,
                    'user_id' => null,
                ]);

            // 10) Form submissions tied to the user's member record: null the
            //     respondent PII + ip/user-agent. (File-type answer blobs were
            //     resolved + queued in scrubUploadedFilesAndDocuments.)
            $memberIds = Member::query()->where('user_id', $user->id)->pluck('id');
            if ($memberIds->isNotEmpty()) {
                FormSubmission::query()
                    ->whereIn('member_id', $memberIds)
                    ->update([
                        'respondent_name' => null,
                        'respondent_phone' => null,
                        'ip_address' => null,
                        'user_agent' => null,
                    ]);
            }

            // 11) Login activity: scrub the user's IP + user-agent footprint.
            LoginActivity::query()
                ->where('user_id', $user->id)
                ->update([
                    'ip_address' => null,
                    'user_agent' => null,
                ]);

            // 12) SMS batch recipients: scrub the phone (NOT NULL) + name snapshot.
            SmsBatchRecipient::query()
                ->where('user_id', $user->id)
                ->update([
                    'phone' => '0000000000',
                    'name_snapshot' => null,
                ]);

            // 13) Loans: unpin the user (notes/purpose are admin-authored, kept).
            Loan::query()
                ->where('user_id', $user->id)
                ->update(['user_id' => null]);

            // 14) Kill push targets so nothing can deliver to the old device.
            DeviceToken::where('user_id', $user->id)->update(['is_active' => false]);

            // 15) Delete web sessions so an open browser session is invalidated.
            DB::table('sessions')->where('user_id', $user->id)->delete();

            // 16) Queue the user's business listings for hard-deletion (no
            //     financial FK references them). The actual delete (image dir +
            //     field_values/audit cascade) runs after commit via ListingService
            //     so a rollback can't orphan the image directory.
            $this->listingIdsToDelete = BusinessListing::query()
                ->where('user_id', $user->id)
                ->pluck('id')
                ->all();

            // 16b) Same for NCDA business listings — the generic path above
            //      only ever covered BusinessListing, so an NCDA-tenant
            //      member's directory listing (and its availability
            //      submissions, scrubbed via ScrubAvailabilityOnNcdaBusinessDeleted)
            //      survived an account deletion untouched until this gap was
            //      closed. Same post-commit-via-service treatment.
            $this->ncdaListingIdsToDelete = NcdaBusinessListing::query()
                ->where('user_id', $user->id)
                ->pluck('id')
                ->all();

            // 17) Professionals: file blobs were collected in step 1; hard-delete
            //     the row so full_name/email/phone/license/address + the legacy
            //     photo_path reference are gone.
            Professional::query()
                ->where('user_id', $user->id)
                ->forceDelete();

            $user->delete(); // soft-delete; the row stays for FK/audit integrity.
        });

        // ── Post-commit: blob + listing deletes ─────────────────────────────
        // Done OUTSIDE the transaction so a rollback can never orphan a blob.
        foreach ($this->listingIdsToDelete as $listingId) {
            $listing = BusinessListing::find($listingId);
            if ($listing !== null) {
                app(ListingService::class)->delete($listing);
            }
        }

        foreach ($this->ncdaListingIdsToDelete as $ncdaListingId) {
            $ncdaListing = NcdaBusinessListing::find($ncdaListingId);
            if ($ncdaListing !== null) {
                app(NcdaListingService::class)->delete($ncdaListing);
            }
        }

        foreach ($this->blobsToDelete as $blob) {
            Storage::disk($blob['disk'])->delete($blob['path']);
        }
    }

    /**
     * Resolve every File / raw blob the user owns through the reference graph,
     * delete the File rows + the document rows that point at them, and QUEUE the
     * disk blobs for post-commit deletion. Resolved via existing references (NOT
     * a files.user_id column — that IDOR fix is a separate tracked follow-up).
     */
    private function scrubUploadedFilesAndDocuments(User $user): void
    {
        $fileIds = collect();

        // User-level photo + banner.
        $fileIds->push($user->profile_photo_file_id, $user->profile_banner_file_id);

        // Member-level photo.
        $fileIds = $fileIds->merge(
            Member::query()->where('user_id', $user->id)->pluck('profile_photo_file_id')
        );

        // member_documents blobs for this user's memberships (the ID documents).
        $memberDocuments = MemberDocument::query()
            ->whereHas('membership.member', fn ($q) => $q->where('user_id', $user->id))
            ->get();
        $fileIds = $fileIds->merge($memberDocuments->pluck('file_id'));

        // Chat attachments authored by the user.
        $fileIds = $fileIds->merge(
            ChatMessage::query()->where('sender_user_id', $user->id)->pluck('attachment_file_id')
        );

        // Support-ticket message attachments authored by the user.
        $fileIds = $fileIds->merge(
            SupportTicketMessage::query()->where('sender_user_id', $user->id)->pluck('attachment_file_id')
        );

        // Membership-request payment-slip blobs + raw membership_request_documents.
        $requestIds = MembershipRequest::query()->where('user_id', $user->id)->pluck('id');
        $fileIds = $fileIds->merge(
            MembershipRequest::query()->where('user_id', $user->id)->pluck('payment_slip_file_id')
        );

        // membership_request_documents store a RAW filepath on the private disk
        // (NO files FK) + original_name/mime_type. Queue the blobs + delete rows.
        $requestDocs = MembershipRequestDocument::query()
            ->whereIn('membership_request_id', $requestIds)
            ->get();
        foreach ($requestDocs as $doc) {
            if (filled($doc->filepath)) {
                $this->queueBlob('private', $doc->filepath);
            }
        }
        if ($requestDocs->isNotEmpty()) {
            MembershipRequestDocument::query()->whereKey($requestDocs->pluck('id'))->delete();
        }

        // Fundraiser payment slips (raw slip_path on private disk + slip_file_id).
        $frPayments = FrPayment::query()
            ->whereIn('fr_donation_id', FrDonation::query()->where('user_id', $user->id)->select('id'))
            ->get();
        foreach ($frPayments as $pay) {
            if (filled($pay->slip_path)) {
                $this->queueBlob('private', $pay->slip_path);
            }
        }
        $fileIds = $fileIds->merge($frPayments->pluck('slip_file_id'));

        // Professional photo/cover File rows + the legacy raw photo_path blob.
        $professionals = Professional::query()->where('user_id', $user->id)->get();
        foreach ($professionals as $pro) {
            if (filled($pro->photo_path)) {
                $this->queueBlob('public', $pro->photo_path);
            }
        }
        $fileIds = $fileIds->merge($professionals->pluck('photo_file_id'));
        $fileIds = $fileIds->merge($professionals->pluck('cover_file_id'));

        // Form-submission FILE-type answers store files.id refs in answers JSON.
        $fileIds = $fileIds->merge($this->fileIdsFromFormAnswers($user));

        // Delete the member_documents rows (they reference file_id with a NOT
        // NULL FK; remove them before deleting the File rows).
        if ($memberDocuments->isNotEmpty()) {
            MemberDocument::query()->whereKey($memberDocuments->pluck('id'))->delete();
        }

        $fileIds = $fileIds->filter()->unique()->values();
        if ($fileIds->isEmpty()) {
            return;
        }

        // Queue each File's disk blob, then delete the File row (post-commit blob
        // delete keeps row + blob consistent under rollback).
        File::query()
            ->whereKey($fileIds)
            ->get()
            ->each(function (File $file): void {
                $this->queueBlob($file->disk, $file->path);
                $file->delete();
            });
    }

    /**
     * Resolve files.id references stored inside the user's member-linked
     * form_submissions answers JSON (FILE-type fields store an int id or an
     * array of int ids under the field key).
     *
     * @return Collection<int, int>
     */
    private function fileIdsFromFormAnswers(User $user): Collection
    {
        $ids = collect();

        $memberIds = Member::query()->where('user_id', $user->id)->pluck('id');
        if ($memberIds->isEmpty()) {
            return $ids;
        }

        $submissions = FormSubmission::query()->whereIn('member_id', $memberIds)->get();
        if ($submissions->isEmpty()) {
            return $ids;
        }

        $fileKeysByForm = [];
        foreach ($submissions->pluck('form_id')->unique() as $formId) {
            $form = Form::query()->with('fields')->find($formId);
            if ($form === null) {
                continue;
            }
            $fileKeysByForm[$formId] = $form->fields
                ->where('type', FieldType::FILE)
                ->pluck('key')
                ->all();
        }

        foreach ($submissions as $submission) {
            $answers = (array) $submission->answers;
            foreach (($fileKeysByForm[$submission->form_id] ?? []) as $key) {
                $value = $answers[$key] ?? null;
                foreach ((array) $value as $maybeId) {
                    if (is_int($maybeId) || (is_string($maybeId) && ctype_digit($maybeId))) {
                        $ids->push((int) $maybeId);
                    }
                }
            }
        }

        return $ids;
    }

    private function queueBlob(string $disk, string $path): void
    {
        $this->blobsToDelete[] = ['disk' => $disk, 'path' => $path];
    }
}
