<?php

namespace App\Livewire\Admin\Membership;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithAddressCapture;
use App\Models\AdminUser;
use App\Models\CertificateIssue;
use App\Models\District;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Province;
use App\Models\RegistrationField;
use App\Services\Documents\RequirementService;
use App\Services\IdCards\IssueService;
use App\Services\IdCards\QrCodeGenerator;
use App\Services\Members\MemberPharmacyDdaService;
use App\Services\Membership\Import\ImportDocumentUploadService;
use App\Rules\ApproximateAspectRatio;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberForm extends Component
{
    use InteractsWithToasts;
    use WithAddressCapture;
    use WithFileUploads;

    public Member $member;

    public ?int $membershipTypeId = null;

    public bool $isActive = true;

    public ?string $memberCode = null;

    public ?string $termStatus = null;

    public string $activeTab = 'overview';

    /**
     * @var array<int, TemporaryUploadedFile>
     */
    public array $pendingDocuments = [];

    public string $accountEmail = '';

    public string $accountPassword = '';

    public string $accountPasswordConfirmation = '';

    public ?int $provinceId = null;

    public ?int $districtId = null;

    public ?int $localLevelId = null;

    public ?string $ddaLicenseNo = null;

    public ?string $pharmacistInChargeName = null;

    public ?string $nextRenewalDate = null;

    public $profileBannerUpload;

    public bool $removeProfileBanner = false;

    public $profilePhotoUpload;

    public bool $removeProfilePhoto = false;

    public function mount(Member $member): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        $this->member = $member->load([
            'user',
            'user.profileBannerFile',
            'profilePhotoFile',
            'membershipType.memberCategories',
            'currentMembershipTerm.invoices.payments',
            'currentMembershipTerm.approver',
            'currentMembershipTerm.memberDocuments.documentType',
            'currentMembershipTerm.memberDocuments.file',
            'memberships' => fn ($q) => $q->with(['invoices.payments', 'approver', 'membershipType'])->orderByDesc('term_start'),
            'invoices' => fn ($q) => $q->with(['payments', 'paymentMethod'])->orderByDesc('created_at'),
            'latestMembershipRequest.documents.documentType',
            'latestMembershipRequest.membershipType',
            'latestMembershipRequest.fieldValues.registrationField',
            'latestMembershipRequest.province',
            'latestMembershipRequest.district',
            'latestMembershipRequest.localLevel',
            'latestMembershipRequest.reviewer',
            'province',
            'district',
            'localLevel',
            'createdByAdmin',
        ]);

        $this->hydrateFromMember();
    }

    private function hydrateFromMember(): void
    {
        $this->membershipTypeId = $this->member->membership_type_id;
        $this->isActive = (bool) $this->member->is_active;
        $this->memberCode = $this->member->member_code;
        $this->termStatus = $this->member->currentMembershipTerm?->status ?? 'pending';

        $this->accountEmail = $this->member->user?->email ?? '';

        $latestRequest = $this->member->latestMembershipRequest;
        $this->provinceId = $this->member->province_id ?? $latestRequest?->province_id;
        $this->districtId = $this->member->district_id ?? $latestRequest?->district_id;
        $this->localLevelId = $this->member->local_level_id ?? $latestRequest?->local_level_id;

        $dda = $this->member->pharmacyDdaInfo()->first();
        $this->ddaLicenseNo = $dda?->dda_license_no;
        $this->pharmacistInChargeName = $dda?->pharmacist_in_charge_name;
        $this->nextRenewalDate = $dda?->next_renewal_date?->toDateString();

        // Hydrate the address block from the member's stored addresses (a no-op
        // for a tenant without the feature).
        $this->initAddresses($this->member);
    }

    /**
     * Persist the member's structured addresses. AddressService derives the
     * choropleth FK triple from the permanent address (§6) and dual-writes the
     * flattened line onto the ID card (§5), so this is the structured replacement
     * for the legacy saveLocation() cascade — kept as its own action so the two
     * stay independent and the existing one is untouched.
     */
    public function saveMemberAddresses(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        $this->validateAddresses();
        $this->saveAddresses($this->member);

        $this->refreshMember();
        $this->toastSuccess(__('membership.admin.members.addresses_updated'));
    }

    public function setTab(string $tab): void
    {
        // Pharmacy-DDA is module-gated: the DDA license info is the ADR
        // precursor, so the tab is only reachable when the tenant has the
        // adr_reporting module enabled. Block crafted requests otherwise.
        if ($tab === 'pharmacy-dda' && ! Settings::isModuleEnabled('adr_reporting')) {
            abort(403);
        }

        $this->activeTab = $tab;

        if ($tab === 'pharmacy-dda') {
            $dda = $this->member->pharmacyDdaInfo()->first();
            $this->ddaLicenseNo = $dda?->dda_license_no;
            $this->pharmacistInChargeName = $dda?->pharmacist_in_charge_name;
            $this->nextRenewalDate = $dda?->next_renewal_date?->toDateString();
        }
    }

    public function updatedProvinceId(): void
    {
        $this->districtId = null;
        $this->localLevelId = null;
    }

    public function updatedDistrictId(): void
    {
        $this->localLevelId = null;
    }

    public function saveLocation(): void
    {
        $validated = $this->validate([
            'provinceId' => ['nullable', 'integer', Rule::exists('provinces', 'id')],
            'districtId' => ['nullable', 'integer', Rule::exists('districts', 'id')],
            'localLevelId' => ['nullable', 'integer', Rule::exists('local_levels', 'id')],
        ]);

        if ($validated['districtId'] && $validated['provinceId']) {
            $district = District::find($validated['districtId']);
            if (! $district || (int) $district->province_id !== (int) $validated['provinceId']) {
                $this->toastError(__('membership.admin.members.district_mismatch'));

                return;
            }
        }

        if ($validated['localLevelId'] && $validated['districtId']) {
            $localLevel = LocalLevel::find($validated['localLevelId']);
            if (! $localLevel || (int) $localLevel->district_id !== (int) $validated['districtId']) {
                $this->toastError(__('membership.admin.members.local_level_mismatch'));

                return;
            }
        }

        $this->member->forceFill([
            'province_id' => $validated['provinceId'] ?: null,
            'district_id' => $validated['districtId'] ?: null,
            'local_level_id' => $validated['localLevelId'] ?: null,
        ])->save();

        $this->refreshMember();
        $this->toastSuccess(__('membership.admin.members.location_updated'));
    }

    public function savePharmacyDda(): void
    {
        // Module gate: a tenant without adr_reporting cannot persist DDA info
        // even via a crafted Livewire call (the tab is hidden for them in the UI).
        abort_unless(Settings::isModuleEnabled('adr_reporting'), 403);

        $validated = $this->validate([
            'ddaLicenseNo' => ['required', 'string', 'max:64'],
            'pharmacistInChargeName' => ['nullable', 'string', 'max:255'],
            'nextRenewalDate' => ['nullable', 'date'],
        ]);

        // next_renewal_date is always written (incl. null) so clearing the date
        // field on the tab clears it on the record; it re-hydrates from the DB
        // when the tab is reopened, so a blank submit is an intentional clear.
        app(MemberPharmacyDdaService::class)->upsert($this->member, [
            'dda_license_no' => $validated['ddaLicenseNo'],
            'pharmacist_in_charge_name' => $validated['pharmacistInChargeName'] ?? null,
            'next_renewal_date' => $validated['nextRenewalDate'] ?? null,
        ]);

        $this->toastSuccess(__('membership.admin.members.pharmacy_dda_saved'));
    }

    public function saveProfileBanner(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        $user = $this->member->user;
        abort_unless($user, 422);

        $this->validate([
            'profileBannerUpload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $disk = 'private';
        $path = $this->profileBannerUpload->store('profile/banners', $disk);

        $file = File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $this->profileBannerUpload->getClientOriginalName(),
            'mime_type' => $this->profileBannerUpload->getMimeType(),
            'size' => $this->profileBannerUpload->getSize(),
            'scope' => 'private',
            'collection' => 'profile_banner',
            // The banner belongs to the MEMBER whose profile this is, not to the
            // admin doing the upload — owner_user_id is the end user who owns the
            // file, and it is what authorizes the files.private download
            // (PrivateFileDownloadController::profileBannerOwnerId). `created_by`
            // still attributes the acting admin.
            'owner_user_id' => $user->id,
            'created_by' => auth('admin')->id(),
        ]);

        // Banner lives on the User model (so non-member users can also have one).
        // The admin form still operates on the member record but writes through
        // to the underlying User.
        $user->forceFill([
            'profile_banner_file_id' => $file->id,
            'profile_banner_path' => null,
        ])->save();

        $this->profileBannerUpload = null;
        $this->removeProfileBanner = false;

        $this->refreshMember();
        $this->toastSuccess(__('membership.admin.members.profile_banner_updated'));
    }

    public function deleteProfileBanner(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        $user = $this->member->user;
        abort_unless($user, 422);

        $user->forceFill([
            'profile_banner_file_id' => null,
            'profile_banner_path' => null,
        ])->save();

        $this->profileBannerUpload = null;
        $this->removeProfileBanner = false;

        $this->refreshMember();
        $this->toastSuccess(__('membership.admin.members.profile_banner_removed'));
    }

    public function saveProfilePhoto(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        $this->validate([
            'profilePhotoUpload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', new ApproximateAspectRatio(1)],
        ]);

        $disk = 'private';
        $path = $this->profilePhotoUpload->store('profile/photos', $disk);

        $file = File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $this->profilePhotoUpload->getClientOriginalName(),
            'mime_type' => $this->profilePhotoUpload->getMimeType(),
            'size' => $this->profilePhotoUpload->getSize(),
            'scope' => 'private',
            'collection' => 'profile_photo',
            // Unlike the banner (which requires a linked user account), a member
            // row can exist BEFORE a user account is linked — e.g. an admin-created
            // or bulk-imported member. owner_user_id is null in that case; the
            // download authorizer (PrivateFileDownloadController::profilePhotoOwnerId)
            // fails closed on a null owner for everyone except an admin holding
            // membership.members.manage, which is exactly who is uploading here, so
            // the preview on this page still renders.
            'owner_user_id' => $this->member->user?->id,
            'created_by' => auth('admin')->id(),
        ]);

        // Photo lives on the MEMBER record (it feeds ID cards/certificates), unlike
        // the banner which lives on the User model.
        $this->member->forceFill([
            'profile_photo_file_id' => $file->id,
            'profile_photo_path' => null,
        ])->save();

        $this->profilePhotoUpload = null;
        $this->removeProfilePhoto = false;

        $this->refreshMember();
        $this->toastSuccess(__('membership.admin.members.profile_photo_updated'));
    }

    public function deleteProfilePhoto(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        // A3 (see InitialsFallbackTest docblock): never bake a placeholder path
        // into profile_photo_path — null lets profilePhotoUrl() return null so
        // client-side UI (hero, id-card render) falls back to initials/blank.
        // Identical to MemberHero::removeAvatar()'s member branch.
        $this->member->forceFill([
            'profile_photo_file_id' => null,
            'profile_photo_path' => null,
        ])->save();

        $this->profilePhotoUpload = null;
        $this->removeProfilePhoto = false;

        $this->refreshMember();
        $this->toastSuccess(__('membership.admin.members.profile_photo_removed'));
    }

    public function updateEmail(): void
    {
        $user = $this->member->user;
        abort_unless($user, 422);

        $validated = $this->validate([
            'accountEmail' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->forceFill([
            'email' => $validated['accountEmail'],
            'email_verified_at' => null,
        ])->save();

        $this->refreshMember();
        $this->toastSuccess(__('membership.admin.members.email_updated'));
    }

    public function updatePassword(): void
    {
        $user = $this->member->user;
        abort_unless($user, 422);

        $validated = $this->validate([
            'accountPassword' => ['required', 'string', 'min:8', 'same:accountPasswordConfirmation'],
            'accountPasswordConfirmation' => ['required', 'string'],
        ], [
            'accountPassword.same' => __('membership.admin.members.password_mismatch'),
        ], [
            'accountPassword' => __('membership.admin.members.new_password_label'),
            'accountPasswordConfirmation' => __('membership.admin.members.confirm_password_label'),
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['accountPassword']),
        ])->save();

        $this->reset(['accountPassword', 'accountPasswordConfirmation']);
        $this->toastSuccess(__('membership.admin.members.password_updated'));
    }

    public function downloadIdCardQr(QrCodeGenerator $qrCodeGenerator): StreamedResponse
    {
        $payload = $this->qrPayload();
        $dataUri = $qrCodeGenerator->generate($payload, 600);
        $binary = base64_decode(substr($dataUri, strlen('data:image/png;base64,')));
        $filename = sprintf('member-%s-qr.png', $this->member->member_code ?: $this->member->id);

        return response()->streamDownload(function () use ($binary) {
            echo $binary;
        }, $filename, ['Content-Type' => 'image/png']);
    }

    public function sendIdCard(NotificationDispatcher $dispatcher): void
    {
        $user = $this->member->user;
        if (! $user) {
            $this->toastError(__('membership.admin.members.member_no_user_account'));

            return;
        }

        $name = $user->name ?: __('membership.dashboard.member_fallback');
        $verificationLink = $this->qrPayload();

        $dispatcher->dispatch([
            'user_id' => $user->id,
            'topic' => 'membership.id_card',
            'type' => 'id_card_sent',
            'title_en' => 'Your membership ID card',
            'title_ne' => 'तपाईंको सदस्यता आईडी कार्ड',
            'body_en' => sprintf('Hi %s, your membership ID card is ready. Open the app to view, share, or download it.', $name),
            'body_ne' => sprintf('नमस्कार %s, तपाईंको सदस्यता आईडी कार्ड तयार छ। अप्लिकेसन खोलेर हेर्नुहोस्।', $name),
            'link' => $verificationLink,
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH | NotificationDispatcher::CHANNEL_EMAIL,
            'created_by' => auth('admin')->id(),
        ]);

        $this->toastSuccess(__('membership.admin.members.id_card_sent'));
    }

    /**
     * Drive the REAL templated ID-card pipeline for this member.
     *
     * Delegates to IssueService::regenerateForMember (Track B contract): it
     * supersedes the member's prior generated issue, builds the payload from the
     * member's CURRENT term via the slot-map, creates a fresh draft with
     * render_status=pending, and dispatches RenderIdCardJob (async). The id-card
     * tab then polls render_status and swaps the legacy mock for the rendered PNG
     * once the render completes.
     */
    public function regenerateIdCard(IssueService $issueService): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        try {
            $issueService->regenerateForMember($this->member, auth('admin')->user());
        } catch (LockTimeoutException) {
            // Another request (a bulk regenerate, the Generate tab, an auto-issue on
            // membership activation) already holds this member's per-recipient issue
            // lock. Theirs wins — a double-dispatch for the same row is exactly what
            // the lock exists to prevent.
            $this->toastError(__('membership.admin.members.id_card_already_issuing'));

            return;
        } catch (\RuntimeException $e) {
            // Tenant has no ID-card template assigned yet (superadmin must pick a
            // design first). Surface it as a clean, actionable message instead of a 500.
            $this->toastError(__('membership.admin.members.id_card_no_design'));

            return;
        }

        $this->toastInfo(__('membership.admin.members.id_card_regen_queued'));
    }

    private function qrPayload(): string
    {
        if ($this->member->member_code) {
            return url('/verify/member/'.$this->member->member_code);
        }

        return url('/verify/member/'.$this->member->id);
    }

    /**
     * The member's CURRENT generated/rendering ID-card issue.
     *
     * scopeCurrent() (Track B) excludes superseded/revoked rows, so the newest
     * remaining issue is what a regenerate just produced — a pending/rendering
     * draft while the job runs, then the ready row carrying the front/back PNG.
     */
    private function currentIdCardIssue(): ?IdCardIssue
    {
        return IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $this->member->id)
            ->current()
            ->with(['file', 'backFile'])
            ->latest('id')
            ->first();
    }

    /**
     * Inline a rendered ID-card PNG as a base64 data URI (private disk has no
     * public URL). Mirrors IdCardGenerator::buildPreviewDataUri.
     */
    private function idCardIssueImage(?File $file): ?string
    {
        if (! $file) {
            return null;
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            return null;
        }

        return 'data:'.($file->mime_type ?: 'image/png').';base64,'.base64_encode($disk->get($file->path));
    }

    public function save(): void
    {
        $this->member->forceFill($this->validateMember());
        $this->member->save();

        $this->maybeUpdateTermStatus();

        $this->syncLifetimeState();

        $this->toastSuccess(__('membership.admin.members.saved'));

        $this->redirect(route('admin.membership.index', ['tab' => 'members']), navigate: true);
    }

    private function syncLifetimeState(): void
    {
        $this->member->load(['membershipType', 'memberships' => fn ($query) => $query->with('membershipType')->whereIn('status', ['active', 'pending'])]);

        $currentTerm = $this->member->currentMembershipTerm;

        if ($currentTerm) {
            $isLifetime = $this->member->membershipType?->is_lifetime
                || ($currentTerm->membershipType && (int) $currentTerm->membershipType->period_months === 0)
                || $currentTerm->term_end === null
                || $currentTerm->is_lifetime;

            $currentTerm->forceFill([
                'is_lifetime' => $isLifetime,
                'term_end' => $isLifetime ? null : $currentTerm->term_end,
                'grace_expires_at' => $isLifetime ? null : $currentTerm->grace_expires_at,
            ])->save();
        }

        $hasLifetimeTerm = $this->member->memberships->contains(fn (Membership $membership) => $membership->is_lifetime);

        $this->member->forceFill([
            'is_lifetime' => $hasLifetimeTerm || (bool) $this->member->membershipType?->is_lifetime,
        ])->save();
    }

    public function uploadDocuments(ImportDocumentUploadService $service): void
    {
        /** @var AdminUser|null $admin */
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof AdminUser, 403);

        $documents = array_filter($this->pendingDocuments);

        if (empty($documents)) {
            $this->toastWarning(__('membership.admin.members.no_files_selected'));

            return;
        }

        $service->uploadDocumentsForMember($this->member, $documents, $admin);

        $this->pendingDocuments = [];

        $this->refreshMember();

        $this->toastSuccess(__('membership.admin.members.documents_uploaded_success'));
    }

    public function render(): View
    {
        $documentRequirements = collect();
        if ($this->member->documents_pending && $this->member->membership_type_id) {
            $documentRequirements = app(ImportDocumentUploadService::class)
                ->requiredDocumentsForMember($this->member);
        }

        $latestRequest = $this->member->latestMembershipRequest;

        $certificates = CertificateIssue::where('member_id', $this->member->id)
            ->with(['template', 'file', 'issuer'])
            ->orderByDesc('issued_at')
            ->get();

        $registrationFields = RegistrationField::where('is_active', true)
            ->orderBy('order_index')
            ->get();

        $membershipTypeRequiredDocs = $this->member->membership_type_id
            ? app(RequirementService::class)->activeRequirementsForMembershipType($this->member->membership_type_id)
            : collect();

        // `name` (the canonical JSON i18n base column) MUST be selected
        // alongside the generated `name_en`/`name_ne` suffix columns:
        // ->localized() (used by the Location tab's <option> labels) reads
        // from the `name` attribute, not the suffix columns. Omitting it left
        // localized() with an empty attribute bag -> every option rendered
        // with blank text, in BOTH locales, even though name_en/name_ne were
        // present and correct.
        $provinces = Province::query()->where('is_active', true)->orderBy('name_en')->get(['id', 'name', 'name_en', 'name_ne']);

        $districts = $this->provinceId
            ? District::query()->where('province_id', $this->provinceId)->where('is_active', true)->orderBy('name_en')->get(['id', 'name', 'name_en', 'name_ne'])
            : collect();

        $localLevels = $this->districtId
            ? LocalLevel::query()->where('district_id', $this->districtId)->where('is_active', true)->orderBy('name_en')->get(['id', 'name', 'name_en', 'name_ne'])
            : collect();

        $idCardQrDataUri = null;
        $currentIdCardIssue = null;
        $idCardFrontImage = null;
        $idCardBackImage = null;
        $idCardRenderState = null;
        $idCardFailureReason = null;

        if ($this->activeTab === 'id-card') {
            $idCardQrDataUri = app(QrCodeGenerator::class)->generate($this->qrPayload(), 220);

            $currentIdCardIssue = $this->currentIdCardIssue();

            if ($currentIdCardIssue) {
                $idCardRenderState = $currentIdCardIssue->render_status ?? 'pending';
                $idCardFailureReason = $currentIdCardIssue->failure_reason;

                if ($idCardRenderState === 'ready' && $currentIdCardIssue->file_id) {
                    $idCardFrontImage = $this->idCardIssueImage($currentIdCardIssue->file);
                    $idCardBackImage = $this->idCardIssueImage($currentIdCardIssue->backFile);
                }
            }
        }

        return view('livewire.admin.membership.member-form', [
            'membershipTypes' => MembershipType::ordered()->get(),
            'statusOptions' => $this->statusOptions(),
            'latestRequest' => $latestRequest,
            'currentTerm' => $this->member->currentMembershipTerm,
            'hasMissingDocuments' => $this->member->hasMissingDocuments(),
            'documentRequirements' => $documentRequirements,
            'membershipTypeRequiredDocs' => $membershipTypeRequiredDocs,
            'allTerms' => $this->member->memberships,
            'allInvoices' => $this->member->invoices,
            'certificates' => $certificates,
            'registrationFields' => $registrationFields,
            'categories' => $this->member->resolvedCategories(),
            'provinces' => $provinces,
            'districts' => $districts,
            'localLevels' => $localLevels,
            'idCardQrDataUri' => $idCardQrDataUri,
            'idCardVerificationUrl' => $this->qrPayload(),
            'currentIdCardIssue' => $currentIdCardIssue,
            'idCardFrontImage' => $idCardFrontImage,
            'idCardBackImage' => $idCardBackImage,
            'idCardRenderState' => $idCardRenderState,
            'idCardFailureReason' => $idCardFailureReason,
        ])->layout('layouts.dashboard', [
            'title' => __('membership.admin.members.detail_title', ['name' => $this->member->user?->name ?? __('membership.admin.members.unknown')]),
        ]);
    }

    private function refreshMember(): void
    {
        $this->member->refresh()->load([
            'user',
            'user.profileBannerFile',
            'profilePhotoFile',
            'membershipType.memberCategories',
            'currentMembershipTerm.invoices.payments',
            'currentMembershipTerm.approver',
            'currentMembershipTerm.memberDocuments.documentType',
            'currentMembershipTerm.memberDocuments.file',
            'memberships' => fn ($q) => $q->with(['invoices.payments', 'approver', 'membershipType'])->orderByDesc('term_start'),
            'invoices' => fn ($q) => $q->with(['payments', 'paymentMethod'])->orderByDesc('created_at'),
            'latestMembershipRequest.documents.documentType',
            'latestMembershipRequest.membershipType',
            'latestMembershipRequest.fieldValues.registrationField',
            'latestMembershipRequest.province',
            'latestMembershipRequest.district',
            'latestMembershipRequest.localLevel',
            'province',
            'district',
            'localLevel',
        ]);

        $this->hydrateFromMember();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateMember(): array
    {
        $validated = $this->validate([
            'membershipTypeId' => [
                'required',
                'integer',
                Rule::exists('membership_types', 'id'),
            ],
            'isActive' => ['boolean'],
            'memberCode' => [
                'nullable',
                'string',
                'size:9',
                'regex:/^[0-9]{9}$/',
                Rule::unique('members', 'member_code')->ignore($this->member->id),
            ],
        ], [], [
            'membershipTypeId' => __('membership.admin.members.form.membership_type'),
            'memberCode' => __('membership.admin.members.form.member_code'),
        ]);

        return [
            'membership_type_id' => $validated['membershipTypeId'],
            'is_active' => (bool) $validated['isActive'],
            'member_code' => $validated['memberCode'] ?: null,
        ];
    }

    private function maybeUpdateTermStatus(): void
    {
        $term = $this->member->currentMembershipTerm;

        if (! $term) {
            return;
        }

        if (! $this->termStatus || ! in_array($this->termStatus, array_keys($this->statusOptions()), true)) {
            return;
        }

        if ($term->status === $this->termStatus) {
            return;
        }

        $term->status = $this->termStatus;

        if ($this->termStatus === 'active' && ! $term->approved_at) {
            $term->approved_at = now();
            $term->approved_by = auth('admin')->id();
        }

        $term->save();
    }

    /**
     * @return array<string, string>
     */
    private function statusOptions(): array
    {
        return [
            'pending' => __('membership.status.pending'),
            'active' => __('membership.status.active'),
            'expired' => __('membership.status.expired'),
            'suspended' => __('membership.status.suspended'),
        ];
    }
}
