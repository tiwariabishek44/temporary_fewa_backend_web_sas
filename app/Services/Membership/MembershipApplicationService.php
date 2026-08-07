<?php

namespace App\Services\Membership;

use App\Events\MembershipRequestSubmitted;
use App\Models\File;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\PaymentMethod;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Documents\RequirementService;
use App\Services\Payments\InvoiceService;
use App\Services\Payments\ManualSlipService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Forms\CalendarSystem;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MembershipApplicationService
{
    public function __construct(
        private readonly MembershipRequestService $requestService,
        private readonly RegistrationFieldService $fieldService,
        private readonly RequirementService $requirementService,
    ) {}

    public function canUserApply(User $user): bool
    {
        if ($user->is_member) {
            return false;
        }

        return ! $user->membershipRequests()
            ->whereIn('status', ['draft', 'pending_review', 'needs_more_info', 'awaiting_payment', 'approved'])
            ->exists();
    }

    /**
     * Get the application schema (fields + document requirements) for a membership type.
     */
    public function getApplicationSchema(int $membershipTypeId): array
    {
        $cfg = DateFieldCalendarConfig::fromSettings();

        $fields = $this->fieldService->activeFieldsForMembershipType($membershipTypeId)
            ->map(function (array $field) use ($cfg): array {
                if ($field['field_type'] === RegistrationField::TYPE_DATE) {
                    $field['options']['allowed_calendars'] = CalendarSystem::normalize(
                        $field['options']['allowed_calendars'] ?? null,
                        $cfg->defaultCalendar,
                    );
                }

                return $field;
            });

        $documentRequirements = $this->requirementService
            ->activeRequirementsForMembershipType($membershipTypeId);

        return [
            'fields' => $fields->values()->all(),
            'document_requirements' => $documentRequirements->values()->all(),
            'settings' => [
                'phone_required' => Settings::getBool('registration.phone_required', true),
                'phone_verification_required' => Settings::getBool('registration.phone_verification_required', false),
                'require_documents' => Settings::getBool('membership.require_documents', true),
                'require_location' => Settings::getBool('membership.require_location', false),
                'terms_text_en' => Settings::get('membership.application_terms_text_en'),
                'terms_text_ne' => Settings::get('membership.application_terms_text_ne'),
                'requires_payment' => Settings::membershipRequiresPayment(),
                'requires_approval' => Settings::membershipRequiresApproval(),
                'has_types' => Settings::membershipHasTypes(),
                'grace_period_days' => Settings::membershipGracePeriodDays(),
                'payment_methods' => Settings::membershipPaymentMethods(),
                'default_calendar' => $cfg->defaultCalendar,
                'both_render_mode' => $cfg->bothRenderMode,
            ],
        ];
    }

    /**
     * Create and submit a membership application (separate from registration).
     *
     * @param  array<string, mixed>  $fieldValues  Keyed by field code
     * @param  array<int, array{path:string, original_name:string|null, mime_type:string|null, size:int|null}>  $documentData
     */
    public function createApplication(
        User $user,
        int $membershipTypeId,
        array $fieldValues,
        array $documentData,
        bool $acceptTerms,
        ?string $phone = null,
        ?int $provinceId = null,
        ?int $districtId = null,
        ?int $localLevelId = null,
        ?int $paymentSlipFileId = null,
        ?string $paymentMethod = null,
    ): MembershipRequest {
        // Canonicalize up front so the users.phone update and the denormalized
        // membership_requests.phone both store the bare 10-digit login form,
        // even for callers that don't route through the controller's merge.
        $phone = PhoneNumber::normalizeNullable($phone);

        if (! $acceptTerms) {
            throw ValidationException::withMessages([
                'accept_terms' => __('You must accept the terms and conditions to continue.'),
            ]);
        }

        // A6: a user whose request sits at needs_more_info may resubmit — we update the
        // SAME row in place rather than creating a duplicate. canUserApply() returns
        // false for needs_more_info (it blocks the Apply CTA), so resolve the resubmit
        // target first and only enforce the no-duplicate guard when there is no
        // needs_more_info request to reuse. Every other live status still blocks.
        $existingNeedsMoreInfo = $user->membershipRequests()
            ->where('status', 'needs_more_info')
            ->latest()
            ->first();

        if (! $existingNeedsMoreInfo && ! $this->canUserApply($user)) {
            throw ValidationException::withMessages([
                'membership_request' => __('You already have an active membership request.'),
            ]);
        }

        $membershipType = MembershipType::query()->where('is_active', true)->findOrFail($membershipTypeId);

        // Pass the acting user so `file`-field answers are ownership-checked
        // (C1 IDOR fix): an applicant may only reference files they uploaded.
        $validatedFields = $this->fieldService->validateFieldValues($fieldValues, $membershipTypeId, $user->id);

        $requireDocuments = Settings::getBool('membership.require_documents', true);
        $documents = $requireDocuments
            ? $this->validateDocuments($documentData, $membershipType->id)
            : $documentData;

        $requiresPayment = Settings::membershipRequiresPayment() && $membershipType->requiresPayment();
        $requiresApproval = Settings::membershipRequiresApproval();
        $gracePeriodDays = Settings::membershipGracePeriodDays();

        return DB::transaction(function () use ($user, $membershipType, $validatedFields, $documents, $phone, $provinceId, $districtId, $localLevelId, $paymentSlipFileId, $requiresPayment, $requiresApproval, $gracePeriodDays, $existingNeedsMoreInfo): MembershipRequest {
            if ($phone) {
                try {
                    $user->update(['phone' => $phone]);
                } catch (UniqueConstraintViolationException $e) {
                    throw ValidationException::withMessages([
                        'phone' => __('validation.unique', ['attribute' => 'phone']),
                    ]);
                }
            }

            // Mirror the PAN answers onto their dedicated user columns.
            $legacyFieldMap = [
                'pan_number_en' => 'pan_number_en',
                'pan_number_ne' => 'pan_number_ne',
            ];
            $userUpdates = [];
            foreach ($legacyFieldMap as $fieldCode => $column) {
                if (isset($validatedFields[$fieldCode])) {
                    $userUpdates[$column] = $validatedFields[$fieldCode];
                }
            }
            if (! empty($userUpdates)) {
                $user->update($userUpdates);
            }

            $customFieldJson = [];
            foreach ($validatedFields as $code => $value) {
                $customFieldJson[$code] = $value;
            }

            $attributes = [
                'user_id' => $user->id,
                'membership_type_id' => $membershipType->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $phone ?? $user->phone,
                'province_id' => $provinceId,
                'district_id' => $districtId,
                'local_level_id' => $localLevelId,
                'pan_number_en' => $validatedFields['pan_number_en'] ?? null,
                'pan_number_ne' => $validatedFields['pan_number_ne'] ?? null,
                'custom_field_values' => $customFieldJson,
                'status' => 'pending_review',
                'payment_status' => $requiresPayment ? 'pending' : 'not_required',
                'payment_slip_file_id' => $paymentSlipFileId,
                'submitted_at' => now(),
                'status_changed_at' => now(),
                'submitted_via' => 'self_service',
            ];

            if ($existingNeedsMoreInfo) {
                // A6: update-in-place — reuse the existing needs_more_info row, transition
                // it back to pending_review, and clear the prior review verdict so it
                // re-enters the queue clean. Wipe stale normalized field values + documents
                // first so the prior submission's data does not accumulate.
                $membershipRequest = $existingNeedsMoreInfo;
                $membershipRequest->forceFill(array_merge($attributes, [
                    'needs_more_info_reason' => null,
                    'reviewed_at' => null,
                    'reviewer_id' => null,
                    'review_notes' => null,
                ]))->save();

                // FIX #3: the request just moved back to pending_review, but the
                // user's gate column is still 'needs_more_info' (which
                // User::userType() does NOT map to 'applicant'). Reset it to the
                // canonical in-review value 'pending' — same as a fresh
                // application — so userType()/the mobile gate report 'applicant'
                // immediately. (The auto-approval block below may overwrite this
                // for an auto-approving type; setting it here keeps the
                // manual-review path correct independent of that block.)
                // membership_application_status is not mass-assignable (privilege
                // gate column) — write it via forceFill.
                $user->forceFill(['membership_application_status' => 'pending'])->save();

                $membershipRequest->fieldValues()->delete();
                $membershipRequest->documents()->delete();

                // FIX #1: void any live (issued/draft) invoice from the prior
                // submission BEFORE the re-issue block below runs — otherwise a
                // payment-required resubmit would leave the original invoice
                // live AND create a second one. Invariant: a request has at most
                // ONE live invoice at a time. void() is a no-op on paid invoices,
                // so a request that was already paid is never disturbed.
                $invoiceService = app(InvoiceService::class);
                $membershipRequest->invoices()
                    ->whereIn('status', [Invoice::STATUS_ISSUED, Invoice::STATUS_DRAFT])
                    ->get()
                    ->each(fn (Invoice $invoice) => $invoiceService->void(
                        $invoice,
                        __('Superseded by applicant resubmission.'),
                    ));
            } else {
                $membershipRequest = MembershipRequest::query()->create($attributes);
            }

            // Store normalized field values
            $activeFields = $this->fieldService->activeFieldsForMembershipType($membershipType->id)->keyBy('code');
            foreach ($validatedFields as $code => $value) {
                $fieldDef = $activeFields->get($code);
                if ($fieldDef) {
                    MembershipRequestFieldValue::query()->create([
                        'membership_request_id' => $membershipRequest->id,
                        'registration_field_id' => $fieldDef['id'],
                        'value' => is_array($value) ? json_encode($value) : $value,
                    ]);
                }
            }

            // Move documents from temp to permanent storage
            $directoriesToCleanup = [];
            foreach ($documents as $documentTypeId => $info) {
                $finalDirectory = "membership_requests/{$membershipRequest->id}";
                Storage::disk('private')->makeDirectory($finalDirectory);
                $targetPath = $finalDirectory.'/'.basename($info['path']);
                Storage::disk('private')->move($info['path'], $targetPath);
                $directoriesToCleanup[] = dirname($info['path']);

                MembershipRequestDocument::query()->create([
                    'membership_request_id' => $membershipRequest->id,
                    'document_type_id' => $documentTypeId,
                    'filepath' => $targetPath,
                    'original_name' => $info['original_name'],
                    'mime_type' => $info['mime_type'],
                    'filesize' => $info['size'],
                ]);
            }

            foreach (array_unique($directoriesToCleanup) as $directory) {
                if (str_starts_with($directory, 'registrations/tmp')) {
                    Storage::disk('private')->deleteDirectory($directory);
                }
            }

            // Auto-generate invoice if payment is required
            if ($requiresPayment) {
                $defaultPaymentMethod = PaymentMethod::query()
                    ->where('is_active', true)
                    ->first();

                if ($defaultPaymentMethod) {
                    $invoice = app(InvoiceService::class)
                        ->issueForRequest(
                            membershipRequest: $membershipRequest,
                            paymentMethod: $defaultPaymentMethod,
                            // Brand-new member: charge the registration fee (which
                            // REPLACES the first renewal fee). Renewals continue to
                            // use default_renewal_charge (see RenewalService).
                            amountNpr: $membershipType->registrationFee(),
                        );

                    // If user submitted a payment slip inline, attach it to the invoice
                    if ($paymentSlipFileId && $invoice) {
                        $slipFile = File::find($paymentSlipFileId);
                        if ($slipFile) {
                            app(ManualSlipService::class)
                                ->submitSlip($invoice, $slipFile, $user->id);
                        }
                    }
                }
            }

            // Determine auto-approval: global flag OR per-type flag
            $shouldAutoApprove = ! $requiresApproval || $membershipType->auto_approve;

            if ($shouldAutoApprove) {
                $membershipRequest->forceFill([
                    'status' => 'approved',
                    'status_changed_at' => now(),
                    'reviewed_at' => now(),
                ])->save();

                // membership_application_status is not mass-assignable (privilege
                // gate column) — write it via forceFill.
                if (! $requiresPayment) {
                    // No payment needed — onboard immediately
                    app(MembershipOnboardingService::class)->handle($membershipRequest);
                    $user->forceFill(['membership_application_status' => 'approved'])->save();
                } elseif ($gracePeriodDays > 0) {
                    // Payment required but grace period active — onboard with grace deadline
                    $membershipRequest->update([
                        'grace_expires_at' => now()->addDays($gracePeriodDays),
                    ]);
                    app(MembershipOnboardingService::class)->handle($membershipRequest);
                    $user->forceFill(['membership_application_status' => 'approved'])->save();
                } else {
                    // Payment required, no grace — wait for payment confirmation
                    $user->forceFill(['membership_application_status' => 'awaiting_payment'])->save();
                }
            } else {
                $user->forceFill(['membership_application_status' => 'pending'])->save();
            }

            // Acknowledge receipt to the applicant (in-app + push). Dispatched
            // inside the transaction to match the BusinessListingSubmitted
            // pattern; the listener is ShouldQueue, so on a real (async) queue
            // it runs after commit, and on the sync test queue the
            // freshly-persisted request is already visible within the tx.
            MembershipRequestSubmitted::dispatch($membershipRequest);

            return $membershipRequest;
        });
    }

    /**
     * Get the current (latest) membership application for a user.
     */
    public function currentApplication(User $user): ?MembershipRequest
    {
        return $user->membershipRequests()
            ->with(['membershipType', 'documents'])
            ->latest()
            ->first();
    }

    /**
     * Get previous (rejected) application data for re-apply pre-fill.
     */
    public function getPreviousApplicationData(User $user): ?array
    {
        $previousRequest = $user->membershipRequests()
            ->where('status', 'rejected')
            ->with(['fieldValues', 'membershipType'])
            ->latest()
            ->first();

        if (! $previousRequest) {
            return null;
        }

        $fieldValues = [];
        foreach ($previousRequest->fieldValues as $fv) {
            $fieldValues[$fv->registrationField?->code ?? $fv->registration_field_id] = $fv->value;
        }

        return [
            'membership_type_id' => $previousRequest->membership_type_id,
            'phone' => $previousRequest->phone,
            'province_id' => $previousRequest->province_id,
            'district_id' => $previousRequest->district_id,
            'local_level_id' => $previousRequest->local_level_id,
            'field_values' => $fieldValues,
            'rejection_reason' => $previousRequest->review_notes,
        ];
    }

    /**
     * @return array<int, array{path:string, original_name:string|null, mime_type:string|null, size:int|null}>
     */
    private function validateDocuments(array $documentData, int $membershipTypeId): array
    {
        $documents = [];

        $requirements = $this->requirementService
            ->activeRequirementsForMembershipType($membershipTypeId)
            ->keyBy('document_type_id');

        foreach ($requirements as $documentTypeId => $requirement) {
            $entry = $documentData[$documentTypeId] ?? null;

            if ($requirement['requirement'] === 'required' && empty($entry)) {
                throw ValidationException::withMessages([
                    'documents.'.$documentTypeId => __(':document is required.', ['document' => $requirement['name_en']]),
                ]);
            }

            if ($entry) {
                $documents[$documentTypeId] = $entry;
            }
        }

        return $documents;
    }
}
