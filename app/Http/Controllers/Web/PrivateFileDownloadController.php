<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AccountingTransaction;
use App\Models\AdrReport;
use App\Models\File;
use App\Models\FrDonation;
use App\Models\FrPayment;
use App\Models\Invoice;
use App\Models\MemberDocument;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\RegistrationField;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PrivateFileDownloadController extends Controller
{
    /**
     * The ONLY collections the fundraiser rule may authorize on the legacy
     * `uploads/` path. Applies to EVERY row it judges, not merely the ones with
     * a null owner.
     *
     * An earlier revision gated only the null-owner arm, on the reasoning that a
     * file whose owner equals the donor is provably the donor's own. True — and
     * irrelevant. The question this branch answers is not "whose file is it" but
     * "may a holder of `fundraiser.payments.review` read it". A member's own
     * `member_document`, `adr_report`, `accounting_receipt` or `payment_slip`,
     * referenced from that member's own donation, satisfied `fileOwner ===
     * donationOwner` and was handed to a fundraiser clerk — bypassing
     * `membership.documents.review` / `adr.reports.view` / `accounting.view`.
     * That row is reachable two ways: planted through `main`'s live guest slip
     * endpoint (bare `File::findOrFail()` behind a skippable email guard), and
     * self-bound by any member through the three-call `submitSlip`.
     *
     * So the collection gate comes FIRST and the owner test only decides which
     * shape of provenance is acceptable behind it.
     *
     * Deliberately just the one label — NOT `payment_slip`. Widening it hands
     * membership payment slips to fundraiser clerks: the same bug one table
     * over. Widen only with evidence about what labels real rows carry, and
     * never past collections the fundraiser role owns. A genuine legacy row
     * carrying some other label stays unopenable, which is exactly today's
     * behaviour (nobody can open any of them), so it fails safe.
     *
     * `App\Console\Commands\AuditFundraiserSlipProvenance` reports rows that fall
     * outside this list. `ApiFrDonationController::submitSlip()` refuses to bind
     * one on the way IN — guard the read and the write.
     */
    private const SLIP_COLLECTIONS = ['fundraiser_slip'];

    public function show(Request $request, string $path): Response
    {
        // Defense-in-depth: reject path traversal before any path-based
        // authorization or disk access. authorizedForPath() parses owner/report
        // ids from the raw path segments, but $disk->download($path) serves the
        // path with `..` segments un-normalized — so without this guard a path
        // like adr/reports/5/../9/secret.jpg could authorize as report 5 while
        // serving report 9's bytes. This protects every collection branch.
        // Legit private-file paths are server-generated and never contain `..`.
        if (str_contains($path, '..') || str_contains(urldecode($path), '..')) {
            abort(404);
        }

        $disk = Storage::disk('private');

        if (! $disk->exists($path)) {
            abort(404);
        }

        if (! $this->authorizedForPath($request, $path)) {
            abort(403, 'Unauthorized download.');
        }

        $filename = basename($path);
        $headers = [
            'Cache-Control' => 'no-store, must-revalidate',
        ];

        if ($request->boolean('preview')) {
            $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';

            return $disk->response(
                $path,
                $filename,
                array_merge($headers, [
                    'Content-Type' => $mimeType,
                    'Content-Disposition' => 'inline; filename="'.$filename.'"',
                ])
            );
        }

        return $disk->download($path, $filename, $headers);
    }

    private function authorizedForPath(Request $request, string $path): bool
    {
        $admin = Auth::guard('admin')->user();
        $member = Auth::guard('web')->user();
        $signedUserId = (int) $request->query('uid', 0);

        // Profile photos uploaded from the WEB profile form land at
        // profile/photos/<uuid>.ext (App\Livewire\User\Profile\MemberHero is the
        // ONLY writer of this prefix). The mobile API writes the same collection
        // to uploads/profile_photo/, handled by the `uploads/` branch below —
        // both share the one authoritative resolver, profilePhotoOwnerId().
        //
        // Ownership is read from files.owner_user_id ONLY, and a null owner FAILS
        // CLOSED. There is deliberately NO "which member/user row claims this file
        // id" fallback: BOTH claim columns (members.profile_photo_file_id and
        // users.profile_photo_file_id) are ATTACKER-WRITABLE via
        // PATCH /api/v1/me/profile (validated only exists:files,id + scope=private,
        // and its ownership guard is null-safe so it no-ops on legacy null-owner
        // files). A claim-based resolver let an attacker point their own column at a
        // victim's orphaned/null-owner photo, become its sole claimant, and read the
        // bytes — a confirmed IDOR. This is the identical rule as profileBannerOwnerId().
        // The deploy backfill (2026_07_14_100000) stamps every single-claimant legacy
        // photo, and every write path stamps at upload, so the rightful owner keeps
        // access; only orphaned/contested legacy rows stay null → 403 for all.
        if (str_starts_with($path, 'profile/photos/')) {
            $file = File::query()
                ->where('path', $path)
                ->first();

            if (! $file) {
                return false;
            }

            $ownerUserId = $this->profilePhotoOwnerId($file);

            if ($ownerUserId === null) {
                return false;
            }

            if ($admin && PermissionHelper::adminCan($admin, 'membership.members.manage')) {
                return true;
            }

            // Cast: getAuthIdentifier() is loosely typed, and a strict === against
            // a string id would silently DENY the genuine owner.
            if ($member && $ownerUserId === (int) $member->getAuthIdentifier()) {
                return true;
            }

            if (! $member && $signedUserId > 0 && $ownerUserId === $signedUserId) {
                return true;
            }

            return false;
        }

        // Profile cover banners uploaded from the WEB surfaces land at
        // profile/banners/<uuid>.ext:
        //   - App\Livewire\User\Profile\Form (the member sets their own cover)
        //   - App\Livewire\Admin\Membership\MemberForm (an admin sets it FOR a
        //     member; the file is still owned by that member's user)
        // The mobile API writes the same collection to uploads/profile_banner/,
        // handled by the `uploads/` branch below — both share one resolver.
        //
        // Without this branch the path matched nothing and fell through to the
        // final `return false`, so a member's own cover 403'd and the hero
        // <img> rendered blank.
        //
        // The rule is deliberately IDENTICAL to a profile photo's — a banner is
        // NOT public. No surface renders another user's banner: the only
        // consumers are App\View\Components\Public\MemberHero (which resolves
        // the cover from the SIGNED-IN user via Auth::guard('web')), the
        // member's own /dashboard/profile form, the owner's own
        // GET /api/v1/me/profile, and the admin member form. So a second
        // authenticated member gets nothing here, exactly as for a photo.
        if (str_starts_with($path, 'profile/banners/')) {
            $file = File::query()
                ->where('path', $path)
                ->where('collection', 'profile_banner')
                ->first();

            if (! $file) {
                return false;
            }

            return $this->authorizeProfileBanner($file, $admin, $member, $signedUserId);
        }

        // ID card template assets (president/secretary signatures, logo) are
        // organization-level images printed on every member's card — not
        // member-private data. They are served through 15-minute temporary
        // signed URLs whose validity is enforced by the `signed.or.sanctum`
        // middleware, so a valid signed request is sufficient authorization.
        if (str_starts_with($path, 'id-cards/templates/')) {
            return File::query()->where('path', $path)->exists();
        }

        if (str_starts_with($path, 'membership_requests/')) {
            $segments = explode('/', $path);
            $requestId = (int) ($segments[1] ?? 0);

            if ($requestId <= 0) {
                return false;
            }

            if ($admin && PermissionHelper::adminCan($admin, 'membership.documents.review')) {
                return true;
            }

            if ($member) {
                return MembershipRequest::query()
                    ->where('id', $requestId)
                    ->where('user_id', $member->id)
                    ->exists();
            }

            // Anonymous request with a valid signed URL — accept if the signed
            // `uid` matches the request owner. Mirrors the profile_photo pattern;
            // needed because Image.network / bare Dio calls from the mobile app
            // don't send the sanctum bearer alongside the signature.
            if (! $member && $signedUserId > 0) {
                return MembershipRequest::query()
                    ->where('id', $requestId)
                    ->where('user_id', $signedUserId)
                    ->exists();
            }
        }

        // ADR (Adverse Drug Reaction) report attachments are private medical
        // records stored at adr/reports/{report_id}/<filename>. Authorize ONLY
        // the owning member, an admin with the ADR report-view permission, or an
        // anonymous-but-signed request whose `uid` matches the report's owning
        // user. A bare valid signature is NOT sufficient (unlike id-card
        // template assets) — these are medical data, so the signature must be
        // bound to the owner.
        if (str_starts_with($path, 'adr/reports/')) {
            $segments = explode('/', $path);
            $reportId = (int) ($segments[2] ?? 0);

            if ($reportId <= 0) {
                return false;
            }

            if ($admin && PermissionHelper::adminCan($admin, 'adr.reports.view')) {
                return true;
            }

            if ($member) {
                return AdrReport::query()
                    ->where('id', $reportId)
                    ->whereHas('member', fn ($query) => $query->where('user_id', $member->id))
                    ->exists();
            }

            // Anonymous request with a valid signed URL — accept only if the
            // signed `uid` matches the report's owning user. Needed because
            // CachedNetworkImage / bare Dio calls from the mobile app don't send
            // the sanctum bearer alongside the signature.
            if (! $member && $signedUserId > 0) {
                return AdrReport::query()
                    ->where('id', $reportId)
                    ->whereHas('member', fn ($query) => $query->where('user_id', $signedUserId))
                    ->exists();
            }

            return false;
        }

        // Form-generator uploads land at form-uploads/<uuid>.ext (private,
        // collection form-uploads) and are referenced by id in a submission's
        // answers. They are admin-only: any admin holding the submissions-view
        // permission may download (the public submitter is anonymous, so there
        // is no owning member to bind a signed uid to — the same admin gate that
        // guards the submissions table guards its file links).
        if (str_starts_with($path, 'form-uploads/')) {
            return $admin !== null
                && PermissionHelper::adminCan($admin, 'form_generator.submissions.view');
        }

        if (str_starts_with($path, 'payments/slips/')) {
            $segments = explode('/', $path);
            $invoiceId = (int) ($segments[2] ?? 0);

            if ($invoiceId <= 0) {
                return false;
            }

            if ($admin && (PermissionHelper::adminCan($admin, 'membership.requests.review') || PermissionHelper::adminCan($admin, 'payments.methods.manage'))) {
                return true;
            }

            if ($member) {
                // Ownership resolves through EITHER the membership request (the
                // applicant path) OR the member row (renewal + imported invoices) —
                // the SAME fail-closed pair App\Livewire\User\Invoices\Show::mount()
                // uses. Checking only the request would 403 a member opening the very
                // slip they just uploaded against their own renewal invoice, which is
                // now reachable from the "View the slip you sent" link on the
                // under-review / rejected / paid states. Both columns resolve to the
                // genuine owner, so this never widens access.
                return Invoice::query()
                    ->where('id', $invoiceId)
                    ->where(function ($query) use ($member): void {
                        $query->whereHas('membershipRequest', fn ($relation) => $relation->where('user_id', $member->id))
                            ->orWhereHas('member', fn ($relation) => $relation->where('user_id', $member->id));
                    })
                    ->exists();
            }
        }

        // Fundraiser donation slips written by the ONE-CALL donate path and the
        // public web donate form land at fundraiser/slips/{donation_id}/<file>
        // (App\Services\Fundraiser\FundraiserSlipService is the only writer of
        // this prefix).
        //
        // There was no branch here at all, so every such path fell through to
        // the method's final `return false` and 403'd for EVERYONE — including
        // the reviewer. That is not a dormant gap: the admin review table has
        // shipped a "View Slip" button since day one
        // (livewire/admin/fundraiser/fr-payment-review-table.blade.php), so
        // admins have been approving money-in against a slip they could not
        // open. This branch is what makes that existing button work.
        //
        // Structure mirrors the payments/slips/ branch above (segment parse →
        // int cast → fail closed → admin → member), but deliberately NOT its
        // permission names: those are the MEMBERSHIP module's
        // (membership.requests.review / payments.methods.manage). The fundraiser
        // reviewer's permission is `fundraiser.payments.review` — the exact
        // string App\Livewire\Admin\Fundraiser\FrPaymentReviewTable::mount()
        // gates on, and the only admin surface that renders these links.
        // GRANT-ONLY, for the same reason as the uploads/ lookup below: this
        // branch may only ever `return true`. A denial falls through to the
        // branches after it and ultimately to the method's closing
        // `return false`, so the deny outcome is identical while the branch is
        // structurally incapable of revoking access another rule would grant.
        if (str_starts_with($path, 'fundraiser/slips/')) {
            $segments = explode('/', $path);
            $donationId = (int) ($segments[2] ?? 0);

            if ($donationId > 0 && $this->authorizeFundraiserSlip(
                FrDonation::query()->find($donationId),
                $admin,
                $member,
                $signedUserId,
            )) {
                return true;
            }
        }

        // Registration custom-field uploads (the `file` field type). These are
        // stored with collection `registration_field` and referenced by id in a
        // membership_request_field_values.value (bare id "123" for a single
        // field, or json_encode([123,124]) for a multiple field). The on-disk
        // PATH differs by upload surface — the web FileUploader writes
        // `registration_field/<uuid>.ext` while the mobile API writes
        // `uploads/registration_field/<uuid>.ext` — so authorize by the File's
        // COLLECTION (path-prefix independent) rather than a path prefix.
        $registrationFile = File::query()
            ->where('path', $path)
            ->where('collection', 'registration_field')
            ->first();

        if ($registrationFile) {
            $owningUserId = $this->registrationFieldFileOwnerId($registrationFile->id);

            if ($owningUserId === null) {
                return false;
            }

            // Reviewers/member managers may view an applicant's uploaded files
            // on the request-review screen (RequestDetail).
            if ($admin && (PermissionHelper::adminCan($admin, 'membership.requests.review') || PermissionHelper::adminCan($admin, 'membership.members.manage'))) {
                return true;
            }

            if ($member && $owningUserId === $member->id) {
                return true;
            }

            if (! $member && $signedUserId > 0 && $owningUserId === $signedUserId) {
                return true;
            }

            return false;
        }

        // Files uploaded via the mobile API (POST /api/v1/files) land at
        // uploads/{collection}/{uuid}.ext and are referenced by row id.
        // Authorize by walking File → owning entity for known collections.
        if (str_starts_with($path, 'uploads/')) {
            $file = File::query()->where('path', $path)->first();

            if (! $file) {
                return false;
            }

            // Fundraiser slips submitted through the THREE-CALL flow
            // (POST /api/v1/files → donate → slip) keep the generic upload path
            // `uploads/{collection}/…`, NOT the fundraiser/slips/ prefix — the
            // service reuses the already-stored File row verbatim. So the branch
            // above never sees them and they would 403 just the same.
            //
            // DISPATCHED by FrPayment.slip_file_id, then NARROWED by collection.
            // The two roles are different and the order matters: the payment row
            // is what identifies a file as a slip candidate (nothing else links
            // them), while `collection` — client-supplied at POST /api/v1/files
            // and therefore not proof of anything — is used only to shrink what
            // this grant-only branch is willing to open. Dispatching on the
            // collection alone would be both unreliable and pointless; refusing
            // to grant outside it is neither.
            //
            // GRANT-ONLY, and that property is load-bearing. `slip_file_id` is
            // ATTACKER-INFLUENCED — it is written from a request body, so a
            // hostile caller can point an FrPayment at somebody else's file id.
            // An inserted branch that could return a NEGATIVE verdict would let
            // that write DELETE access: referencing a victim's member_document
            // from a fundraiser payment would shadow the member_document branch
            // below and permanently lock out both the owner and the reviewing
            // admin, from one unauthenticated call. So this branch may only ever
            // `return true`; on anything else it FALLS THROUGH and the file is
            // judged by its own collection's rule exactly as before. An inserted
            // branch can then only ever add access, never remove it.
            $fundraiserPayment = FrPayment::query()
                ->where('slip_file_id', $file->id)
                ->first();

            if ($fundraiserPayment) {
                $slipDonation = $fundraiserPayment->donation;

                // PROVENANCE CHECK. Unlike the fundraiser/slips/ prefix — where
                // the service wrote the file into the donation's own directory,
                // so the link is structural — an `uploads/` file is bound to the
                // payment only by the attacker-influenced slip_file_id column.
                // So the file and the donation must have the SAME owner before
                // that link authorizes anything.
                //
                // The NULL case is deliberately NOT treated as a mismatch for the
                // reviewing admin. `files.owner_user_id` only exists from
                // migration 2026_06_28_120000, while fr_payments date from
                // 2026_04_03 — so roughly twelve weeks of REAL three-call slips
                // carry a null file owner against a non-null donor, and no
                // backfill covers them. Failing closed on those would leave the
                // reviewer unable to open genuine money-in slips forever, which
                // is the very bug this whole change set exists to fix. Absent
                // provenance on rows that predate the column is not the same
                // thing as attacker-supplied provenance.
                //
                // TWO INDEPENDENT QUESTIONS, and both must be answered before the
                // payment link authorizes anything.
                //
                // (a) IS THIS FILE A FUNDRAISER SLIP AT ALL? — the collection
                //     gate, and it applies to EVERY row, not just the ones with
                //     an absent owner. A matched owner proves the file belongs to
                //     the donor; it says nothing about whether the FUNDRAISER
                //     ROLE may read it. A member's own member_document /
                //     adr_report / accounting_receipt / payment_slip, bound to
                //     that member's own donation, passes `fileOwner ===
                //     donationOwner` — and gating only the null arm handed all
                //     four to any admin with `fundraiser.payments.review`,
                //     bypassing membership.documents.review / adr.reports.view /
                //     accounting.view. Two live routes to such a row: planted via
                //     `main`'s public guest slip endpoint (bare
                //     File::findOrFail() behind a skippable email guard, so the
                //     victim's own file against the victim's own donation), and
                //     self-bound by any member through the three-call submitSlip.
                //     `collection` is client-supplied at POST /api/v1/files with
                //     no server constraint, so it is not a trustworthy statement
                //     about provenance — but as a NARROWING filter it is sound:
                //     it can only ever shrink what this grant-only branch opens.
                //
                // (b) DOES THE PROVENANCE HOLD? — normally the file and the
                //     donation must have the SAME owner. Unlike the
                //     fundraiser/slips/ prefix, where the service wrote the file
                //     into the donation's own directory and the link is
                //     structural, an `uploads/` file is bound to the payment only
                //     by the attacker-influenced slip_file_id column.
                //
                //     The NULL case is deliberately NOT treated as a mismatch for
                //     the reviewing admin. `files.owner_user_id` only exists from
                //     migration 2026_06_28_120000, while fr_payments date from
                //     2026_04_03, and only profile_photo/profile_banner were
                //     backfilled — so a real three-call slip can carry a null file
                //     owner against a genuine donor. Failing closed on those would
                //     leave the reviewer unable to open genuine money-in slips
                //     forever, which is the very bug this change set exists to
                //     fix. Absent provenance on rows that predate the column is
                //     not the same thing as attacker-supplied provenance — and
                //     with (a) in front of it, the worst an attacker gains from
                //     the tolerance is a file already labelled `fundraiser_slip`.
                //
                //     Note the null test is on the FILE OWNER alone, not on a
                //     mismatch: a guest donation has a null user_id, so a planted
                //     null-owner file would otherwise satisfy `null === null` on
                //     the strict arm and skip the reviewer requirement.
                //
                // Self-service (member / signed uid) never gets the null
                // tolerance. No surface renders a fundraiser slip to a member
                // today — the admin review table is the only consumer — so nothing
                // legitimate depends on the loose path.
                $fileOwner = $file->owner_user_id === null ? null : (int) $file->owner_user_id;
                $donationOwner = $slipDonation?->user_id === null ? null : (int) $slipDonation->user_id;

                $isReviewer = $admin !== null
                    && PermissionHelper::adminCan($admin, 'fundraiser.payments.review');

                $provenanceOk = in_array($file->collection, self::SLIP_COLLECTIONS, true)
                    && ($fileOwner === null
                        ? $isReviewer
                        : $fileOwner === $donationOwner);

                if ($slipDonation && $provenanceOk && $this->authorizeFundraiserSlip(
                    $slipDonation,
                    $admin,
                    $member,
                    $signedUserId,
                )) {
                    return true;
                }
            }

            if ($file->collection === 'payment_slip') {
                if ($admin && (PermissionHelper::adminCan($admin, 'membership.requests.review') || PermissionHelper::adminCan($admin, 'payments.methods.manage'))) {
                    return true;
                }

                if ($member) {
                    return MembershipRequest::query()
                        ->where('payment_slip_file_id', $file->id)
                        ->where('user_id', $member->id)
                        ->exists();
                }
            }

            if ($file->collection === 'member_document') {
                $document = MemberDocument::query()
                    ->where('file_id', $file->id)
                    ->with('membership.member')
                    ->first();

                $owner = $document?->membership?->member;

                if (! $owner) {
                    return false;
                }

                if ($admin && PermissionHelper::adminCan($admin, 'membership.documents.review')) {
                    return true;
                }

                if ($member && $owner->user_id === $member->id) {
                    return true;
                }

                if (! $member && $signedUserId > 0 && $owner->user_id === $signedUserId) {
                    return true;
                }
            }

            if ($file->collection === 'profile_photo') {
                // Same authoritative resolver + fail-closed rule as the web
                // profile/photos/ branch: ownership from files.owner_user_id ONLY,
                // never from the attacker-writable members/users claim columns.
                // Before this the owner was inferred from whichever member/user row
                // referenced the id, which a claimant can satisfy — the same IDOR
                // that the profile_banner branch already closed via owner_user_id.
                // The backfill (2026_07_14_100000) covers BOTH member- and
                // user-referenced legacy photos, and every upload path stamps at
                // creation (web MemberHero, mobile POST /api/v1/files, and the
                // form-lead importer), so genuine owners keep access; null-owner
                // (orphaned / contested) rows fail closed for everyone.
                $ownerUserId = $this->profilePhotoOwnerId($file);

                if ($ownerUserId === null) {
                    return false;
                }

                // Member managers AND membership reviewers may view an applicant's
                // photo — the reviewer needs it on the request-review screen
                // (RequestDetail) to verify the application (e.g. imported leads
                // whose photo lives on User.profile_photo_file_id).
                if ($admin && (PermissionHelper::adminCan($admin, 'membership.members.manage') || PermissionHelper::adminCan($admin, 'membership.requests.review'))) {
                    return true;
                }

                if ($member && $ownerUserId === (int) $member->getAuthIdentifier()) {
                    return true;
                }

                if (! $member && $signedUserId > 0 && $ownerUserId === $signedUserId) {
                    return true;
                }
            }

            if ($file->collection === 'profile_banner') {
                return $this->authorizeProfileBanner($file, $admin, $member, $signedUserId);
            }

            if ($file->collection === 'accounting_receipt') {
                $transaction = AccountingTransaction::query()
                    ->where('receipt_file_id', $file->id)
                    ->first();

                if (! $transaction) {
                    return false;
                }

                if ($admin && PermissionHelper::adminCan($admin, 'accounting.view')) {
                    return true;
                }

                if ($admin && $transaction->recorded_by_admin_user_id === $admin->id) {
                    return true;
                }
            }
        }

        // Receipts uploaded via the admin web upload path land at
        // accounting/receipts/{transaction_id}/<filename>.
        if (str_starts_with($path, 'accounting/receipts/')) {
            $segments = explode('/', $path);
            $transactionId = (int) ($segments[2] ?? 0);

            if ($transactionId <= 0) {
                return false;
            }

            $transaction = AccountingTransaction::query()
                ->where('id', $transactionId)
                ->first();

            if (! $transaction) {
                return false;
            }

            if ($admin && PermissionHelper::adminCan($admin, 'accounting.view')) {
                return true;
            }

            if ($admin && $transaction->recorded_by_admin_user_id === $admin->id) {
                return true;
            }
        }

        return false;
    }

    /**
     * Authorize a fundraiser donation slip, from EITHER submission surface
     * (one-call `fundraiser/slips/{id}/…`, or three-call `uploads/…` resolved
     * through FrPayment.slip_file_id).
     *
     * The rule:
     *   - an admin holding `fundraiser.payments.review` — the single permission
     *     FrPaymentReviewTable (the only surface that links these files) gates
     *     on. Deliberately NOT the membership permissions the neighbouring
     *     payments/slips/ branch uses; those would let membership clerks read
     *     fundraiser slips while 403ing the actual fundraiser reviewers.
     *   - the donating user (web guard), or
     *   - an anonymous request whose SIGNED `uid` is the donating user — the
     *     mobile app's Image.network / bare Dio calls don't send the sanctum
     *     bearer alongside the signature, the same reason the adr/reports/ and
     *     membership_requests/ branches carry this case. A bare valid signature
     *     is NOT sufficient: it must be bound to the owner.
     *
     * FAILS CLOSED on a missing donation AND on a donation with a null
     * `user_id`. `fr_donations.user_id` is nullable (guest donations), so a
     * loose comparison would make `null == null` true and hand a guest
     * donation's slip to any caller — the very short-circuit bug this change
     * fixes on the write side. A guest donation consequently has no
     * self-service viewer at all; only the reviewing admin can open it. That is
     * the intended outcome while the product is authenticated-donors-only.
     */
    private function authorizeFundraiserSlip(
        ?FrDonation $donation,
        ?Authenticatable $admin,
        ?Authenticatable $member,
        int $signedUserId,
    ): bool {
        if (! $donation) {
            return false;
        }

        if ($admin && PermissionHelper::adminCan($admin, 'fundraiser.payments.review')) {
            return true;
        }

        $ownerUserId = $donation->user_id === null ? null : (int) $donation->user_id;

        if ($ownerUserId === null) {
            return false;
        }

        // Cast: getAuthIdentifier() is loosely typed, and a strict === against a
        // string id would silently DENY the genuine owner.
        if ($member && $ownerUserId === (int) $member->getAuthIdentifier()) {
            return true;
        }

        if (! $member && $signedUserId > 0 && $ownerUserId === $signedUserId) {
            return true;
        }

        return false;
    }

    /**
     * Authorize a profile cover banner (collection `profile_banner`), from
     * EITHER upload surface (web `profile/banners/`, mobile `uploads/profile_banner/`).
     *
     * The rule — identical to a profile photo's, deliberately no wider:
     *   - the owning user (web guard), or
     *   - an admin holding `membership.members.manage` (the same single
     *     permission the admin MemberForm banner panel already requires), or
     *   - an anonymous request whose SIGNED `uid` is the owner (mobile
     *     Image.network / bare Dio calls don't send the sanctum bearer
     *     alongside the signature).
     * Everyone else — including a DIFFERENT authenticated member — is denied.
     * A bare valid signature is NOT sufficient: the signature must be bound to
     * the owner.
     */
    private function authorizeProfileBanner(
        File $file,
        ?Authenticatable $admin,
        ?Authenticatable $member,
        int $signedUserId,
    ): bool {
        $ownerUserId = $this->profileBannerOwnerId($file);

        if ($ownerUserId === null) {
            return false;
        }

        if ($admin && PermissionHelper::adminCan($admin, 'membership.members.manage')) {
            return true;
        }

        // Cast: getAuthIdentifier() is loosely typed, and a strict === against a
        // string id would silently DENY the genuine owner.
        if ($member && $ownerUserId === (int) $member->getAuthIdentifier()) {
            return true;
        }

        if (! $member && $signedUserId > 0 && $ownerUserId === $signedUserId) {
            return true;
        }

        return false;
    }

    /**
     * Resolve the user who owns a profile-banner file — from the authoritative
     * `files.owner_user_id` ONLY. A null owner FAILS CLOSED (returns null): no
     * one may read a banner whose ownership isn't stamped.
     *
     * `owner_user_id` is stamped at upload time to the END USER the banner
     * belongs to (the member themselves on the self-service path; the target
     * member — NOT the acting admin — when an admin sets a cover from
     * MemberForm), and the deploy pipeline's backfill migration stamps it onto
     * every single-claimant legacy banner BEFORE this code serves traffic. So
     * every legitimately-owned current banner has a non-null owner and keeps
     * working.
     *
     * There is deliberately NO "which user row references this file id"
     * fallback. That column (`users.profile_banner_file_id`) is
     * ATTACKER-WRITABLE — `PATCH /api/v1/me/profile` validates a submitted
     * `profile_banner_file_id` only as `exists:files,id` + `scope === 'private'`,
     * so any caller can point their own column at a file they never uploaded.
     * A claim-based resolver let an attacker read a victim's ORPHANED
     * (0-live-reference), still-null-owner legacy banner by becoming its sole
     * claimant, and simultaneously let a 2-claimant contest DENY the legitimate
     * owner their own cover. Reading owner_user_id and nothing else removes both:
     * the only files that stay null after the backfill are orphaned or contested
     * legacy rows, and nobody legitimately needs to read those — they SHOULD 403.
     */
    private function profileBannerOwnerId(File $file): ?int
    {
        return $file->owner_user_id !== null ? (int) $file->owner_user_id : null;
    }

    /**
     * Resolve the user who owns a profile-photo file — from the authoritative
     * `files.owner_user_id` ONLY. A null owner FAILS CLOSED (returns null).
     *
     * Identical contract to profileBannerOwnerId(), and for the identical reason:
     * the two columns that reference a photo — `members.profile_photo_file_id` and
     * `users.profile_photo_file_id` — are BOTH attacker-writable through
     * PATCH /api/v1/me/profile (`exists:files,id` + `scope === 'private'`, with a
     * null-safe ownership guard that no-ops on legacy null-owner files). Inferring
     * ownership from "which row claims this id" let an attacker read a victim's
     * orphaned/null-owner photo by becoming its sole claimant — a confirmed IDOR.
     *
     * `owner_user_id` is stamped at upload on every path (web MemberHero, mobile
     * POST /api/v1/files, the form-lead importer) and the deploy backfill
     * (2026_07_14_100000) stamps every single-claimant legacy photo across BOTH
     * referencing columns BEFORE this code serves traffic, so the genuine owner
     * keeps access. The only files that stay null are orphaned or contested legacy
     * rows, which nobody legitimately needs to read — they SHOULD 403.
     */
    private function profilePhotoOwnerId(File $file): ?int
    {
        return $file->owner_user_id !== null ? (int) $file->owner_user_id : null;
    }

    /**
     * Resolve the user who owns a registration-field file upload.
     *
     * The authoritative source is `files.owner_user_id`, stamped at upload time
     * (web FileUploader / mobile POST /api/v1/files) to the authenticated end
     * user. Reading it directly is what closes the cross-applicant IDOR: before
     * this, ownership was inferred from whichever value-row referenced the id
     * FIRST, so an attacker who submitted a victim's id "owned" it for authz.
     *
     * For legacy rows uploaded before owner_user_id existed (owner is null), fall
     * back to the value-row walk: find the membership_request_field_values row of
     * a `file`-TYPE field that actually references this id (decode-confirmed to
     * avoid like over-matches and scalar-field value collisions) and return its
     * request's user_id. New uploads always carry an owner, so the fallback only
     * serves historical data.
     */
    private function registrationFieldFileOwnerId(int $fileId): ?int
    {
        $owner = File::query()->whereKey($fileId)->value('owner_user_id');

        if ($owner !== null) {
            return (int) $owner;
        }

        // --- Legacy fallback (null-owner rows only) ---
        $fileFieldIds = RegistrationField::query()
            ->where('field_type', RegistrationField::TYPE_FILE)
            ->pluck('id');

        if ($fileFieldIds->isEmpty()) {
            return null;
        }

        $row = MembershipRequestFieldValue::query()
            ->whereIn('registration_field_id', $fileFieldIds)
            ->where(function ($query) use ($fileId): void {
                $query->where('value', (string) $fileId)
                    // JSON int-array membership (no quotes around ints):
                    // "[123]", "[123,124]", "[124,123]". Over-matches like
                    // "[1230]" are filtered by the precise decode re-check below.
                    ->orWhere('value', 'like', '%'.$fileId.'%');
            })
            ->with('membershipRequest:id,user_id')
            ->get()
            ->first(function (MembershipRequestFieldValue $candidate) use ($fileId): bool {
                // like-matching can over-match (e.g. 12 matches 123); confirm the
                // id is actually present by decoding the stored value precisely.
                return in_array($fileId, $this->decodeFileIds($candidate->value), true);
            });

        return $row?->membershipRequest?->user_id;
    }

    /**
     * @return array<int, int>
     */
    private function decodeFileIds(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        $raw = is_array($decoded) ? $decoded : [$value];

        return array_values(array_filter(
            array_map(static fn ($v): int => (int) $v, $raw),
            static fn (int $id): bool => $id > 0,
        ));
    }
}
