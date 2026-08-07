<?php

namespace App\Services\Membership;

use App\Models\AdminUser;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\Documents\RequirementService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Membership\AdminPhotoCopySetting;
use App\Support\Membership\MembershipTermResolver;
use App\Support\Membership\ProfilePhotoCopier;
use App\Support\Phone\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminOnboardService
{
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly RequirementService $requirements,
        private readonly RegistrationFieldService $fieldService
    ) {}

    /**
     * @param  array{name:string,email:?string,phone:string}  $userData  email is OPTIONAL (null when the member has none)
     * @param  array<int, UploadedFile>  $documents  keyed by document_type_id
     * @param  array<string, mixed>  $fieldValues  validated dynamic field values keyed by field code
     * @param  bool  $skipDocuments  When true, skip document storage and mark member as documents_pending
     *
     * term_end is NOT an admin input — it (and grace_expires_at) are derived
     * from $termStart via MembershipTermResolver, the same RenewalAnchor-backed
     * logic the public applicant path (MembershipOnboardingService) uses, so
     * both "doors" into membership agree on the same term_end for equivalent
     * membership-type/date scenarios.
     */
    public function onboard(
        array $userData,
        int $membershipTypeId,
        string $termStatus,
        ?string $termStart,
        array $documents,
        AdminUser $adminUser,
        array $fieldValues = [],
        string $accountSource = Member::ACCOUNT_SOURCE_ADMIN_MANUAL,
        ?string $plainPassword = null,
        bool $skipDocuments = false
    ): Member {
        $termStatus = $this->normalizeTermStatus($termStatus);

        // Canonicalize to the bare 10-digit login form. This is the shared choke
        // point for BOTH admin manual create and Excel bulk import (both call
        // onboard()), so the created users.phone + membership_requests.phone
        // always match what the login resolver derives.
        $userData['phone'] = PhoneNumber::normalizeNullable($userData['phone'] ?? null);

        // Collapse a blank/whitespace-only email to a real null AT THE SHARED
        // CHOKEPOINT — both callers funnel through here (MemberCreate::save and
        // MemberImportService, the latter passing '' for a blank cell via
        // normaliseRow). Without this, bulk import would write users.email = ''
        // and the SECOND email-less row would throw a raw QueryException on
        // users_email_unique. Storing null instead keeps email-less rows distinct
        // (MySQL: many NULLs, one ''). Mirrors the phone normalize above.
        $userData['email'] = filled($userData['email'] ?? null) ? trim((string) $userData['email']) : null;

        // Guard with filled() exactly like the phone check below: email is now
        // optional, and `where('email', null)` compiles to `WHERE email IS NULL`,
        // which would false-positive "already exists" against ANY earlier
        // null-email member. Only run the duplicate check when an email is given.
        if (filled($userData['email'] ?? null) && User::query()->where('email', $userData['email'])->exists()) {
            throw ValidationException::withMessages([
                'email' => __('A user with this email already exists.'),
            ]);
        }

        if (filled($userData['phone'] ?? null) && User::query()->where('phone', $userData['phone'])->exists()) {
            throw ValidationException::withMessages([
                'phone' => __('A user with this phone number already exists.'),
            ]);
        }

        return $this->db->transaction(function () use ($userData, $membershipTypeId, $termStatus, $termStart, $documents, $adminUser, $fieldValues, $accountSource, $plainPassword, $skipDocuments): Member {
            $membershipType = MembershipType::query()->findOrFail($membershipTypeId);

            // Mirror the PAN answers onto their dedicated user columns.
            $legacyFieldMap = [
                'pan_number_en' => 'pan_number_en',
                'pan_number_ne' => 'pan_number_ne',
            ];
            $legacyUserData = [];
            foreach ($legacyFieldMap as $fieldCode => $column) {
                if (isset($fieldValues[$fieldCode])) {
                    $legacyUserData[$column] = $fieldValues[$fieldCode];
                }
            }

            $user = User::query()->create(array_merge([
                'name' => $userData['name'],
                'email' => $userData['email'],
                'phone' => $userData['phone'],
                'password' => Hash::make($plainPassword ?? str()->random(12)),
                'preferred_locale' => app()->getLocale(),
            ], $legacyUserData));

            // is_member / is_active are not mass-assignable — set explicitly.
            $user->forceFill([
                'is_member' => true,
                'is_active' => $termStatus !== 'expired',
            ])->save();

            $request = MembershipRequest::query()->create([
                'user_id' => $user->id,
                'membership_type_id' => $membershipTypeId,
                'name' => $user->name,
                'phone' => $userData['phone'],
                // membership_requests.email is NOT NULL (indexed, NOT unique), so
                // this audit-snapshot column coerces a null email to '' rather
                // than requiring a second nullable-column migration. '' is safe
                // here precisely because there is no unique index on this column —
                // the empty-string collision only bites uniquely-indexed
                // users.email, which stores a real NULL instead (see User::create
                // above + the make-email-nullable migration).
                'email' => $userData['email'] ?? '',
                'pan_number_en' => $fieldValues['pan_number_en'] ?? null,
                'pan_number_ne' => $fieldValues['pan_number_ne'] ?? null,
                'custom_field_values' => $fieldValues,
                'status' => $termStatus === 'pending' ? 'pending_review' : 'approved',
                'payment_status' => $termStatus === 'active' ? 'paid' : 'not_required',
                'submitted_at' => now(),
                'reviewed_at' => now(),
                'reviewer_id' => $adminUser->id,
                'submitted_via' => $accountSource,
                'created_by_admin_id' => $adminUser->id,
                'auto_verified_at' => now(),
                'status_changed_at' => now(),
                'awaiting_payment_at' => $termStatus === 'active' ? now() : null,
            ]);

            // Store normalized field values
            $activeFields = $this->fieldService->activeFieldsForMembershipType($membershipTypeId)->keyBy('code');
            foreach ($fieldValues as $code => $value) {
                $fieldDef = $activeFields->get($code);
                if ($fieldDef) {
                    MembershipRequestFieldValue::query()->create([
                        'membership_request_id' => $request->id,
                        'registration_field_id' => $fieldDef['id'],
                        'value' => is_array($value) ? json_encode($value) : $value,
                    ]);
                }
            }

            if (! $skipDocuments) {
                $storedDocuments = $this->storeDocuments($request, $documents, $adminUser);

                $requiredCount = $this->requirements
                    ->activeRequirementsForMembershipType($membershipTypeId)
                    ->count();

                if ($storedDocuments->isEmpty() && $requiredCount > 0) {
                    throw ValidationException::withMessages([
                        'documents' => __('Admin-created members must include required documents.'),
                    ]);
                }
            }

            $isLifetime = (bool) $membershipType->is_lifetime;
            $member = Member::query()->create([
                'user_id' => $user->id,
                'membership_type_id' => $membershipTypeId,
                'account_source' => $accountSource,
                'is_lifetime' => $isLifetime,
                'documents_pending' => $skipDocuments,
            ]);

            // is_active / created_by_admin_id are not mass-assignable — set explicitly.
            $member->forceFill([
                'is_active' => $termStatus !== 'expired',
                'created_by_admin_id' => $adminUser->id,
            ])->save();

            // WS2 admin-parity — copy the admin-uploaded applicant photo onto
            // the member profile, mirroring the public path's copy-once-if-
            // empty step (MembershipOnboardingService::copyApplicantPhotoToMember).
            // Gated behind a per-tenant setting (default OFF; Rolpali seeded
            // ON) so every other tenant keeps today's behaviour unchanged —
            // see AdminPhotoCopySetting.
            if (AdminPhotoCopySetting::isEnabled()) {
                // Admin manual-add: acting user is null, so the uploaded
                // file's owner_user_id must be null (admin-uploaded-on-
                // behalf) — never an applicant's own file. Matches
                // RegistrationFieldService::ownedFileRule()'s C1 semantics
                // for this exact path.
                ProfilePhotoCopier::copy($request, $member, null);
            }

            $startDate = $termStart ? Carbon::parse($termStart) : now();
            $endDate = MembershipTermResolver::resolveTermEnd($startDate, $isLifetime, (int) $membershipType->period_months);
            $graceExpiresAt = MembershipTermResolver::computeGrace($endDate);

            $membership = Membership::query()->create([
                'member_id' => $member->id,
                'membership_type_id' => $membershipTypeId,
                'term_start' => $startDate,
                'term_end' => $endDate,
                'is_lifetime' => $isLifetime,
                'grace_expires_at' => $graceExpiresAt,
                'status' => $termStatus,
                'approved_by' => $termStatus === 'active' ? $adminUser->id : null,
                'approved_at' => $termStatus === 'active' ? now() : null,
            ]);

            if ($termStatus === 'expired' && ! $isLifetime && $membership->term_end === null) {
                $membership->term_end = now()->subDay();
                $membership->save();
            }

            return $member->load(['user', 'membershipType', 'currentMembershipTerm', 'latestMembershipRequest.documents']);
        });
    }

    /**
     * @param  array<int, UploadedFile>  $documents
     */
    private function storeDocuments(MembershipRequest $request, array $documents, AdminUser $adminUser): Collection
    {
        $requirements = $this->requirements
            ->activeRequirementsForMembershipType($request->membership_type_id)
            ->keyBy('document_type_id');

        $stored = collect();

        foreach ($requirements as $documentTypeId => $requirement) {
            /** @var UploadedFile|null $uploaded */
            $uploaded = $documents[$documentTypeId] ?? null;

            if (! $uploaded) {
                continue;
            }

            $directory = 'membership_requests/'.$request->id;
            $filename = str()->uuid().'.'.$uploaded->getClientOriginalExtension();
            $path = $uploaded->storeAs($directory, $filename, 'private');

            $stored->push(
                $request->documents()->create([
                    'document_type_id' => $documentTypeId,
                    'filepath' => $path,
                    'original_name' => $uploaded->getClientOriginalName(),
                    'mime_type' => $uploaded->getMimeType(),
                    'filesize' => $uploaded->getSize(),
                    'status' => 'approved',
                    'verified_at' => now(),
                    'verified_by' => $adminUser->id,
                ]),
            );
        }

        return $stored;
    }

    private function normalizeTermStatus(string $termStatus): string
    {
        return in_array($termStatus, ['pending', 'active', 'expired', 'suspended'], true)
            ? $termStatus
            : 'pending';
    }
}
