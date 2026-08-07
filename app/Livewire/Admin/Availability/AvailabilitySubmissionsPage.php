<?php

namespace App\Livewire\Admin\Availability;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Services\Availability\AvailabilitySubmissionService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin moderation queue for one network's availability submissions
 * (Phase 2 / Task 8). Every lookup is scoped with
 * `where('network_id', $this->networkId)->findOrFail($id)` so a
 * submission id belonging to another network 404s (ModelNotFoundException),
 * mirroring the network-scoping pattern in AvailabilityFieldsPage.
 *
 * The list orders pending-first (`status='pending' desc, submitted_at`) so
 * admins land on outstanding work. approve()/reject() delegate the actual
 * state transition + audit log to AvailabilitySubmissionService (Task 3);
 * this component only authorizes, scopes the lookup, and captures the
 * reject reason via validation (mirroring BusinessDirectory\Detail).
 */
class AvailabilitySubmissionsPage extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public int $networkId;

    /** Id of the submission whose inline reject-reason input is open, or null. */
    public ?int $editingId = null;

    public string $rejectReason = '';

    public function mount(AvailabilityNetwork $network): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.moderate')) {
            abort(403);
        }

        $this->networkId = $network->id;
    }

    public function approve(int $id): void
    {
        $this->guardModerate();

        $submission = AvailabilitySubmission::where('network_id', $this->networkId)->findOrFail($id);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();
        app(AvailabilitySubmissionService::class)->approve($submission, $admin);

        if ($this->editingId === $id) {
            $this->cancelReject();
        }

        $this->toastSuccess(__('availability.approved_toast'));
    }

    public function startReject(int $id): void
    {
        $this->editingId = $id;
        $this->rejectReason = '';
        $this->resetErrorBag('rejectReason');
    }

    public function cancelReject(): void
    {
        $this->editingId = null;
        $this->rejectReason = '';
        $this->resetErrorBag('rejectReason');
    }

    public function reject(int $id): void
    {
        $this->guardModerate();

        $this->validate([
            'rejectReason' => ['required', 'string', 'max:500'],
        ]);

        $submission = AvailabilitySubmission::where('network_id', $this->networkId)->findOrFail($id);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();
        app(AvailabilitySubmissionService::class)->reject($submission, $admin, $this->rejectReason);

        $this->rejectReason = '';
        $this->editingId = null;
        $this->toastSuccess(__('availability.rejected_toast'));
    }

    private function guardModerate(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.moderate')) {
            abort(403);
        }
    }

    public function render(): View
    {
        $network = AvailabilityNetwork::with('fields')->findOrFail($this->networkId);

        $submissions = AvailabilitySubmission::where('network_id', $this->networkId)
            ->with('district:id,name_en,name_ne')
            ->orderByRaw("status = 'pending' desc")
            ->orderBy('submitted_at')
            ->paginate(20);

        return view('livewire.admin.availability.availability-submissions-page', [
            'network' => $network,
            'submissions' => $submissions,
        ])->layout('layouts.dashboard');
    }
}
