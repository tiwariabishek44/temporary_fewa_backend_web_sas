<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Services\Documents\RequirementService;
use App\Support\Api\ApiResponse;
use App\Support\Cache\TenantCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentRequirementController extends Controller
{
    public function __construct(private readonly RequirementService $requirementService) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'membership_type_id' => ['required', 'integer', 'exists:membership_types,id'],
            'lang' => ['nullable', 'in:en,ne'],
        ]);

        $membershipTypeId = (int) $data['membership_type_id'];
        $locale = $data['lang'] ?? app()->getLocale();

        $documents = TenantCache::remember(
            "doc_requirements:{$membershipTypeId}",
            now()->addHour(),
            fn () => $this->requirementService->activeRequirementsForMembershipType($membershipTypeId)
        )->map(function (array $requirement) use ($locale) {
                $name = $locale === 'ne' && $requirement['name_ne'] ? $requirement['name_ne'] : $requirement['name_en'];
                $description = $locale === 'ne' && $requirement['description_ne'] ? $requirement['description_ne'] : $requirement['description_en'];
                $notes = $locale === 'ne' && $requirement['notes_ne'] ? $requirement['notes_ne'] : $requirement['notes_en'];

                return [
                    'document_type_id' => $requirement['document_type_id'],
                    'code' => $requirement['code'],
                    'name' => $name,
                    'name_en' => $requirement['name_en'],
                    'name_ne' => $requirement['name_ne'],
                    'description_en' => $requirement['description_en'],
                    'description_ne' => $requirement['description_ne'],
                    'description' => $description,
                    'requirement' => $requirement['requirement'],
                    'notes_en' => $requirement['notes_en'],
                    'notes_ne' => $requirement['notes_ne'],
                    'notes' => $notes,
                ];
            })
            ->values();

        return ApiResponse::success([
            'membership_type_id' => $membershipTypeId,
            'documents' => $documents,
        ]);
    }
}
