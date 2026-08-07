<?php

namespace App\Livewire\User\Availability;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Services\Availability\AvailabilitySubmissionService;
use App\Services\Availability\Exceptions\OwnerNotEligibleException;
use App\Support\Availability\AvailabilityAnswerValidator;
use App\Support\Availability\BusinessSourceResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Owner-facing "/you/availability" page (Phase 2, Tasks 5-6). Lists every
 * published AvailabilityNetwork the current user is eligible to join — i.e.
 * where BusinessSourceResolver resolves an approved listing for the user on
 * that network's business_source — together with their current submission
 * status, then lets them submit/edit via a modal that writes through
 * AvailabilitySubmissionService::submitForOwner() (pending-only, two-version
 * design; approval/rejection is admin-only elsewhere).
 *
 * Renders in the "You" app shell (layouts/you), NOT the dark admin shell: the
 * page is a member self-service destination under /you/*, it is now a tile in
 * the /you shortcut grid (MemberShortcuts), and MemberShell derives the shell's
 * sub-page list from that grid — so the layout here and the shell's own idea of
 * its pages must agree. The shell carries the toast root this component's
 * toastSuccess()/toastError() calls need.
 */
class NetworksPanel extends Component
{
    use InteractsWithToasts;

    public bool $showForm = false;

    public ?int $activeNetworkId = null;

    /**
     * Deliberately untyped (not `bool`) so a radio input's raw "1"/"0" string
     * value round-trips through wire:model without relying on PHP's weak
     * scalar-coercion on a typed property assignment. Cast to bool explicitly
     * wherever it is consumed.
     */
    public $available = true;

    /** @var array<string, mixed> */
    public array $custom_fields = [];

    public function mount(): void
    {
        abort_unless(auth('web')->user(), 401);
    }

    public function openForm(int $networkId): void
    {
        $network = AvailabilityNetwork::query()
            ->where('status', 'published')
            ->findOrFail($networkId);

        $ref = app(BusinessSourceResolver::class)
            ->for($network->business_source)
            ->forUser($this->userId());

        if ($ref === null) {
            $this->toastError(__('availability.owner_not_eligible'));

            return;
        }

        $submission = $this->findSubmission($network, $ref->id);

        // Prefill from whatever is currently "in flight" (pending) or, absent
        // that, the last published values — never a mix of the two.
        $values = $submission?->pending ?? ($submission ? [
            'is_available' => $submission->is_available,
            'custom_fields' => $submission->custom_fields,
        ] : null);

        $this->activeNetworkId = $network->id;
        $this->available = (bool) ($values['is_available'] ?? true);
        $this->custom_fields = (array) ($values['custom_fields'] ?? []);
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->reset(['activeNetworkId', 'custom_fields']);
        $this->available = true;
        $this->showForm = false;
        $this->resetErrorBag();
    }

    public function submit(AvailabilitySubmissionService $svc): void
    {
        if ($this->activeNetworkId === null) {
            return;
        }

        $network = AvailabilityNetwork::query()->findOrFail($this->activeNetworkId);

        // AvailabilityAnswerValidator's conditional-field exclude rules read
        // request()->input('custom_fields.<key>') (built for the raw HTTP
        // PublicFormSubmitRequest flow) — Livewire's own validate() validates
        // against $this->getDataForValidation(), which never touches the
        // request. Merge the live buffer into the request so a conditional
        // field's source answer resolves correctly here too.
        request()->merge(['custom_fields' => $this->custom_fields]);

        $this->validate(array_merge(
            ['available' => ['required', 'boolean']],
            (new AvailabilityAnswerValidator)->rules($network),
        ));

        try {
            $svc->submitForOwner($network, $this->userId(), (bool) $this->available, $this->custom_fields);
        } catch (OwnerNotEligibleException) {
            $this->toastError(__('availability.owner_not_eligible'));

            return;
        }

        $this->toastSuccess(__('availability.owner_saved'));
        $this->closeForm();
    }

    public function render(): View
    {
        $userId = $this->userId();
        $resolver = app(BusinessSourceResolver::class);

        $items = AvailabilityNetwork::query()
            ->where('status', 'published')
            ->orderBy('title_en')
            ->get()
            ->map(fn (AvailabilityNetwork $network) => $this->buildItem($network, $resolver, $userId))
            ->filter()
            ->values();

        [$activeNetwork, $activeFields, $activeBusinessName] = $this->activeFormContext($items);

        return view('livewire.user.availability.networks-panel', [
            'items' => $items,
            'activeNetwork' => $activeNetwork,
            'activeFields' => $activeFields,
            'activeBusinessName' => $activeBusinessName,
        ])->layout('layouts.you');
    }

    /**
     * @return array<int, mixed> [AvailabilityNetwork|null, Collection, string|null]
     */
    private function activeFormContext(Collection $items): array
    {
        if (! $this->showForm || $this->activeNetworkId === null) {
            return [null, collect(), null];
        }

        $active = $items->firstWhere('network.id', $this->activeNetworkId);
        if ($active === null) {
            return [null, collect(), null];
        }

        return [$active['network'], $active['network']->fields, $active['ref']->name];
    }

    /**
     * @return array{network: AvailabilityNetwork, ref: \App\Support\Availability\BusinessRef, submission: ?AvailabilitySubmission, status: string, reject_reason: ?string}|null
     */
    private function buildItem(AvailabilityNetwork $network, BusinessSourceResolver $resolver, int $userId): ?array
    {
        $ref = $resolver->for($network->business_source)->forUser($userId);
        if ($ref === null) {
            return null;
        }

        $submission = $this->findSubmission($network, $ref->id);

        return [
            'network' => $network,
            'ref' => $ref,
            'submission' => $submission,
            'status' => $submission->status ?? 'none',
            'reject_reason' => $submission->reject_reason ?? null,
        ];
    }

    private function findSubmission(AvailabilityNetwork $network, int $businessId): ?AvailabilitySubmission
    {
        return AvailabilitySubmission::query()
            ->where('network_id', $network->id)
            ->where('business_source', $network->business_source)
            ->where('business_id', $businessId)
            ->first();
    }

    private function userId(): int
    {
        return (int) auth('web')->id();
    }
}
