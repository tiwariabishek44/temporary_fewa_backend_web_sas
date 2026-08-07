<?php

namespace App\Services\Membership;

use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\Documents\RequirementService;
use App\Support\Phone\PhoneNumber;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MembershipRequestService
{
    private const BLOCKING_STATUSES = [
        'draft',
        'pending_review',
        'needs_more_info',
        'awaiting_payment',
        'approved',
    ];

    public function __construct(
        private readonly RequirementService $requirementService,
    ) {}

    public function ensureUserCanCreate(User $user): void
    {
        $hasBlocking = $user->membershipRequests()
            ->whereIn('status', self::BLOCKING_STATUSES)
            ->exists();

        if ($hasBlocking) {
            throw ValidationException::withMessages([
                'membership_request' => __('You already have an active membership request.'),
            ]);
        }
    }

    public function create(User $user, array $input): MembershipRequest
    {
        // Canonicalize to the bare 10-digit login form before it lands on
        // users.phone / membership_requests.phone below.
        if (array_key_exists('phone', $input)) {
            $input['phone'] = PhoneNumber::normalizeNullable($input['phone']);
        }

        $membershipType = $this->resolveActiveType($input['membership_type_id'] ?? null);

        $this->ensureUserCanCreate($user);

        return DB::transaction(function () use ($user, $membershipType, $input): MembershipRequest {
            $user->fill([
                'name' => $input['name'] ?? $user->name,
                'phone' => $input['phone'] ?? $user->phone,
            ])->save();

            $phone = $input['phone'] ?? $user->phone;

            /** @var MembershipRequest $request */
            $request = $user->membershipRequests()->create([
                'membership_type_id' => $membershipType->id,
                'name' => $input['name'] ?? $user->name,
                'phone' => $phone,
                'email' => $user->email,
                'status' => 'draft',
                'payment_status' => $membershipType->requiresPayment() ? 'pending' : 'not_required',
                'submitted_at' => null,
                'status_changed_at' => now(),
                'awaiting_payment_at' => null,
                'needs_more_info_reason' => null,
                'submitted_via' => 'self_service',
                'created_by_admin_id' => null,
                'auto_verified_at' => null,
            ]);

            return $request;
        });
    }

    public function update(MembershipRequest $request, array $input): MembershipRequest
    {
        if (! in_array($request->status, ['draft', 'needs_more_info'], true)) {
            throw ValidationException::withMessages([
                'membership_request' => __('Request cannot be edited in its current status.'),
            ]);
        }

        if (array_key_exists('phone', $input)) {
            $input['phone'] = PhoneNumber::normalizeNullable($input['phone']);
        }

        $membershipType = $this->resolveActiveType($input['membership_type_id'] ?? $request->membership_type_id);

        $request->fill([
            'membership_type_id' => $membershipType->id,
            'name' => $input['name'] ?? $request->name,
            'phone' => $input['phone'] ?? $request->phone,
        ]);

        if ($request->status === 'needs_more_info') {
            $request->status = 'draft';
            $request->needs_more_info_reason = null;
        }

        $request->status_changed_at = now();
        $request->save();

        return $request;
    }

    public function submit(MembershipRequest $request): MembershipRequest
    {
        if (! in_array($request->status, ['draft', 'needs_more_info'], true)) {
            throw ValidationException::withMessages([
                'membership_request' => __('Request cannot be submitted in its current status.'),
            ]);
        }

        $requirements = $this->requirementService
            ->activeRequirementsForMembershipType($request->membership_type_id)
            ->filter(fn (array $requirement) => $requirement['requirement'] === 'required');

        $missingDocuments = $requirements
            ->reject(function (array $requirement) use ($request) {
                return $request->documents()->where('document_type_id', $requirement['document_type_id'])->exists();
            })
            ->values();

        if ($missingDocuments->isNotEmpty()) {
            $messages = [];
            foreach ($missingDocuments as $document) {
                $messages[] = __(':document is required.', ['document' => $document['name_en']]);
            }

            throw ValidationException::withMessages([
                'documents' => $messages,
            ]);
        }

        $request->status = 'pending_review';
        $request->submitted_at = now();
        $request->status_changed_at = now();
        $request->needs_more_info_reason = null;
        $request->save();

        return $request;
    }

    public function cancel(MembershipRequest $request, ?string $reason = null): MembershipRequest
    {
        if (! in_array($request->status, ['draft', 'pending_review', 'needs_more_info'], true)) {
            throw ValidationException::withMessages([
                'membership_request' => __('Request cannot be cancelled in its current status.'),
            ]);
        }

        $request->status = 'cancelled';
        $request->status_changed_at = now();
        $request->awaiting_payment_at = null;
        $request->needs_more_info_reason = null;
        $request->review_notes = $reason;
        $request->save();

        return $request;
    }

    /**
     * @return Collection<int, MembershipRequest>
     */
    public function historyForUser(User $user): Collection
    {
        return $user->membershipRequests()
            ->with(['membershipType'])
            ->latest()
            ->get();
    }

    private function resolveActiveType(?int $typeId): MembershipType
    {
        if (! $typeId) {
            throw ValidationException::withMessages([
                'membership_type_id' => __('Membership type is required.'),
            ]);
        }

        $type = MembershipType::query()
            ->where('is_active', true)
            ->find($typeId);

        if (! $type) {
            throw ValidationException::withMessages([
                'membership_type_id' => __('Selected membership type is unavailable.'),
            ]);
        }

        return $type;
    }
}
