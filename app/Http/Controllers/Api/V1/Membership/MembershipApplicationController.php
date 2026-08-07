<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\RegistrationService;
use App\Support\Api\ApiResponse;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MembershipApplicationController extends Controller
{
    public function __construct(
        private readonly MembershipApplicationService $applicationService,
        private readonly RegistrationService $registrationService,
    ) {}

    /**
     * GET /api/v1/membership/application/schema?membership_type_id=X
     */
    public function schema(Request $request): JsonResponse
    {
        $hasTypes = Settings::membershipHasTypes();

        $validated = $request->validate([
            'membership_type_id' => [$hasTypes ? 'required' : 'nullable', 'integer', 'exists:membership_types,id'],
        ]);

        $membershipTypeId = $validated['membership_type_id']
            ?? Settings::defaultMembershipTypeId();

        if (! $membershipTypeId) {
            return ApiResponse::error('NO_DEFAULT_TYPE', 'No default membership type configured.', [], 422);
        }

        $schema = $this->applicationService->getApplicationSchema($membershipTypeId);

        // Include previous application data for reapply pre-fill
        /** @var \App\Models\User|null $user */
        $user = $request->user();
        if ($user && Settings::getBool('membership.allow_reapply', true)) {
            $schema['previous_application'] = $this->applicationService->getPreviousApplicationData($user);
        }

        return ApiResponse::success($schema);
    }

    /**
     * POST /api/v1/membership/application
     */
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $hasTypes = Settings::membershipHasTypes();
        $requiresPayment = Settings::membershipRequiresPayment();

        // Canonicalize before the unique check so "+977 98…" is measured against
        // stored "98…" — the same bare 10-digit form the login resolver derives.
        if (is_string($request->input('phone'))) {
            $request->merge(['phone' => PhoneNumber::normalize($request->input('phone'))]);
        }

        $validated = $request->validate([
            'membership_type_id' => [$hasTypes ? 'required' : 'nullable', 'integer', 'exists:membership_types,id'],
            'phone' => [
                'nullable',
                'string',
                'max:25',
                Rule::unique('users', 'phone')->ignore($user->id),
            ],
            'accept_terms' => ['required', 'accepted'],
            'fields' => ['nullable', 'array'],
            'documents' => ['nullable', 'array'],
            'documents.*.code' => ['required_with:documents', 'string'],
            'documents.*.filename' => ['nullable', 'string'],
            'documents.*.content' => ['required_with:documents', 'string'],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'local_level_id' => ['nullable', 'integer', 'exists:local_levels,id'],
            'payment_slip_file_id' => [$requiresPayment ? 'nullable' : 'prohibited', 'integer', 'exists:files,id'],
            'payment_method' => [$requiresPayment ? 'nullable' : 'prohibited', 'string', 'in:manual_slip,esewa,khalti,bank_transfer,pay_later'],
        ]);

        $membershipTypeId = $validated['membership_type_id']
            ?? Settings::defaultMembershipTypeId();

        if (! $membershipTypeId) {
            return ApiResponse::error('NO_DEFAULT_TYPE', 'No default membership type configured.', [], 422);
        }

        $fieldValues = $validated['fields'] ?? [];

        // Prepare documents from base64 payload
        $documentData = [];
        if (! empty($validated['documents'])) {
            $documentData = $this->registrationService->prepareDocumentsFromPayload(
                $validated['documents'],
                $membershipTypeId,
            );
        }

        $membershipRequest = $this->applicationService->createApplication(
            user: $user,
            membershipTypeId: $membershipTypeId,
            fieldValues: $fieldValues,
            documentData: $documentData,
            acceptTerms: true,
            phone: $validated['phone'] ?? null,
            provinceId: $validated['province_id'] ?? null,
            districtId: $validated['district_id'] ?? null,
            localLevelId: $validated['local_level_id'] ?? null,
            paymentSlipFileId: $validated['payment_slip_file_id'] ?? null,
            paymentMethod: $validated['payment_method'] ?? null,
        );

        return ApiResponse::success([
            'membership_request' => [
                'id' => $membershipRequest->id,
                'status' => $membershipRequest->status,
                'payment_status' => $membershipRequest->payment_status,
                'requires_payment' => $membershipRequest->payment_status !== 'not_required',
                'membership_type_id' => $membershipRequest->membership_type_id,
                'submitted_at' => $membershipRequest->submitted_at?->toIso8601String(),
            ],
        ], status: 201);
    }

    /**
     * GET /api/v1/membership/application/status
     */
    public function status(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $application = $this->applicationService->currentApplication($user);

        if (! $application) {
            return ApiResponse::success([
                'application' => null,
                'can_apply' => $this->applicationService->canUserApply($user),
            ]);
        }

        return ApiResponse::success([
            'application' => [
                'id' => $application->id,
                'status' => $application->status,
                'payment_status' => $application->payment_status,
                'membership_type' => $application->membershipType ? [
                    'id' => $application->membershipType->id,
                    'name_en' => $application->membershipType->name_en,
                    'name_ne' => $application->membershipType->name_ne,
                ] : null,
                'submitted_at' => $application->submitted_at?->toIso8601String(),
                'reviewed_at' => $application->reviewed_at?->toIso8601String(),
                'review_notes' => $application->review_notes,
                'needs_more_info_reason' => $application->needs_more_info_reason,
            ],
            'can_apply' => $this->applicationService->canUserApply($user),
            'payments_enabled' => Settings::isModuleEnabled('payments'),
        ]);
    }
}
