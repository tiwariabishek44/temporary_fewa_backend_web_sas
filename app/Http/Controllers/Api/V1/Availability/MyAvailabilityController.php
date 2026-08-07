<?php

namespace App\Http\Controllers\Api\V1\Availability;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Availability\StoreMyAvailabilityRequest;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use App\Services\Availability\AvailabilitySubmissionService;
use App\Services\Availability\Exceptions\OwnerNotEligibleException;
use App\Support\Api\ApiResponse;
use App\Support\Availability\BusinessSourceResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mobile/owner-facing counterpart to the "/you/availability" Livewire panel
 * ([NetworksPanel.php](app/Livewire/User/Availability/NetworksPanel.php)):
 * list the published networks the caller is eligible to join (i.e.
 * BusinessSourceResolver resolves an approved listing for them on that
 * network's business_source) together with their current submission status,
 * and let them submit/edit via AvailabilitySubmissionService::submitForOwner()
 * — pending-only, two-version design; approval/rejection stays admin-only.
 *
 * Routes registered in [tenant-api.php](routes/tenant-api.php) under
 * `auth:sanctum` + `module:availability_networks`.
 */
class MyAvailabilityController extends Controller
{
    public function __construct(
        private readonly AvailabilitySubmissionService $service,
        private readonly BusinessSourceResolver $resolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $locale = (string) ($request->query('lang') ?? app()->getLocale());
        $userId = (int) $request->user()->id;

        $items = AvailabilityNetwork::query()
            ->where('status', 'published')
            ->orderBy('title_en')
            ->get()
            ->map(fn (AvailabilityNetwork $network) => $this->buildItem($network, $userId, $locale))
            ->filter()
            ->values()
            ->all();

        return ApiResponse::success(['items' => $items]);
    }

    public function store(StoreMyAvailabilityRequest $request, AvailabilityNetwork $network): JsonResponse
    {
        $validated = $request->validated();

        try {
            $submission = $this->service->submitForOwner(
                $network,
                (int) $request->user()->id,
                (bool) $validated['available'],
                $validated['custom_fields'] ?? [],
            );
        } catch (OwnerNotEligibleException $e) {
            return ApiResponse::error('OWNER_NOT_ELIGIBLE', $e->getMessage(), [], 403);
        }

        return ApiResponse::success(['submission' => $this->serializeSubmission($submission)]);
    }

    /**
     * @return array<string, mixed>|null null when the caller has no approved
     *                                    listing on this network's business source
     */
    private function buildItem(AvailabilityNetwork $network, int $userId, string $locale): ?array
    {
        $ref = $this->resolver->for($network->business_source)->forUser($userId);
        if ($ref === null) {
            return null;
        }

        $submission = AvailabilitySubmission::query()
            ->where('network_id', $network->id)
            ->where('business_source', $network->business_source)
            ->where('business_id', $ref->id)
            ->first();

        return [
            'network' => [
                'id' => $network->id,
                'slug' => $network->slug,
                'title' => $network->title($locale),
                'description' => $locale === 'ne'
                    ? ($network->description_ne ?: $network->description_en)
                    : $network->description_en,
            ],
            'fields' => $network->fields->map(fn (AvailabilityNetworkField $field) => [
                'key' => $field->key,
                'type' => $field->type,
                'label' => $field->label($locale),
                'required' => (bool) $field->is_required,
                'options' => $field->options_json ?? [],
            ])->all(),
            'status' => $this->statusPayload($submission),
        ];
    }

    /**
     * The caller's current submission status for a network — `none` when
     * they've never submitted, otherwise the submission's own status
     * (pending/approved/rejected). "Current values" mirror
     * NetworksPanel::openForm()'s prefill rule: whatever is in-flight
     * (`pending`) or, absent that, the last published values — never a mix.
     *
     * @return array{status: string, reject_reason: ?string, available: ?bool, custom_fields: array<string, mixed>}
     */
    private function statusPayload(?AvailabilitySubmission $submission): array
    {
        if ($submission === null) {
            return [
                'status' => 'none',
                'reject_reason' => null,
                'available' => null,
                'custom_fields' => [],
            ];
        }

        $values = $submission->pending ?? [
            'is_available' => $submission->is_available,
            'custom_fields' => $submission->custom_fields,
        ];

        return [
            'status' => $submission->status,
            'reject_reason' => $submission->reject_reason,
            'available' => $values['is_available'] ?? null,
            'custom_fields' => $values['custom_fields'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSubmission(AvailabilitySubmission $submission): array
    {
        $submission->refresh();

        return [
            'id' => $submission->id,
            'network_id' => $submission->network_id,
            'status' => $submission->status,
            'available' => $submission->pending['is_available'] ?? null,
            'custom_fields' => $submission->pending['custom_fields'] ?? [],
            'submitted_at' => optional($submission->submitted_at)->toIso8601String(),
        ];
    }
}
