<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Documents\RequirementService;
use App\Services\Membership\RegistrationService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileCompletionController extends Controller
{
    public function __construct(
        private readonly RegistrationFieldService $fieldService,
        private readonly RequirementService $requirementService,
        private readonly RegistrationService $registrationService,
    ) {}

    /**
     * GET /api/v1/profile/completion-schema?membership_type_id=X
     */
    public function schema(Request $request): JsonResponse
    {
        $request->validate([
            'membership_type_id' => ['required', 'integer', 'exists:membership_types,id'],
        ]);

        $membershipTypeId = (int) $request->input('membership_type_id');

        $fields = $this->fieldService->activeFieldsForMembershipType($membershipTypeId);
        $documents = $this->requirementService->activeRequirementsForMembershipType($membershipTypeId);

        return ApiResponse::success([
            'fields' => $fields->values()->all(),
            'document_requirements' => $documents->values()->all(),
            'settings' => [
                'phone_required' => Settings::getBool('registration.phone_required', true),
                'phone_verification_required' => Settings::getBool('registration.phone_verification_required', false),
                'profile_completion_required' => Settings::getBool('registration.profile_completion_required', true),
            ],
        ]);
    }

    /**
     * POST /api/v1/profile/complete
     */
    public function complete(Request $request): JsonResponse
    {
        $request->validate([
            'membership_type_id' => ['required', 'integer', 'exists:membership_types,id'],
            'fields' => ['nullable', 'array'],
            'documents' => ['nullable', 'array'],
            'documents.*.code' => ['required', 'string'],
            'documents.*.filename' => ['required', 'string'],
            'documents.*.content' => ['required', 'string'],
            'phone' => ['nullable', 'string', 'max:25'],
            'accept_terms' => ['accepted'],
        ]);

        $user = $request->user();
        $membershipTypeId = (int) $request->input('membership_type_id');

        // Prepare documents from base64 payload
        $documentData = [];
        if ($request->has('documents') && ! empty($request->input('documents'))) {
            $documentData = $this->registrationService->prepareDocumentsFromPayload(
                $request->input('documents'),
                $membershipTypeId
            );
        }

        $membershipRequest = $this->registrationService->completeProfile(
            user: $user,
            membershipTypeId: $membershipTypeId,
            fieldValues: $request->input('fields', []),
            documentData: $documentData,
            acceptTerms: $request->boolean('accept_terms'),
            phone: $request->input('phone'),
        );

        return ApiResponse::success([
            'membership_request' => [
                'id' => $membershipRequest->id,
                'status' => $membershipRequest->status,
                'membership_type_id' => $membershipRequest->membership_type_id,
            ],
            'profile_completed' => true,
        ], status: 201);
    }
}
