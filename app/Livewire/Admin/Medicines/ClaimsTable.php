<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MedicineClaim;
use App\Services\Medicines\MedicineClaimService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin → Brands → Claims (§8): the medicine-claims list. "Admin can revoke."
 *
 * The SUPPLY claim only (§6.3) — "this business SELLS Lukast 4mg". Company
 * identity claims are a different verb on a different table and live in the
 * Submissions queue; the two are deliberately not merged into one screen.
 *
 * Unlike Submissions this is a LIST, not a queue: an approved claim is the normal
 * resting state (a category configured `instant` under §7.2 never queues at all),
 * so this screen exists mainly to see who supplies what and to revoke. Pending
 * claims — from a `queue` category — can also be actioned here, which is why
 * approve/reject live alongside revoke.
 */
class ClaimsTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: '')]
    public string $status = '';

    /** The row a reason is being typed for, and which verb it is for. */
    public ?int $actioningId = null;

    public string $action = '';

    public string $reason = '';

    /**
     * INDEPENDENT GATE — see SubmissionsQueue::mount(). `medicines.moderate`,
     * because revoking a claim is moderation, not catalog CRUD.
     */
    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.moderate'),
            403
        );
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function startAction(int $id, string $action): void
    {
        if (! in_array($action, ['reject', 'revoke'], true)) {
            return;
        }

        $this->actioningId = $id;
        $this->action = $action;
        $this->reason = '';
    }

    public function cancelAction(): void
    {
        $this->actioningId = null;
        $this->action = '';
        $this->reason = '';
    }

    public function approve(int $id, MedicineClaimService $claims): void
    {
        $this->assertMayModerate();

        // Scoped to PENDING: re-approving an already-approved claim from a stale
        // tab would write a duplicate audit row and re-notify the supplier.
        $claim = MedicineClaim::query()->whereKey($id)->where('status', MedicineClaim::STATUS_PENDING)->first();

        if ($claim === null) {
            return;
        }

        $claims->approve($claim, auth('admin')->user());

        $this->toastSuccess(__('medicines.claims.approved'));
    }

    public function reject(int $id, MedicineClaimService $claims): void
    {
        $this->assertMayModerate();

        $this->validate(
            ['reason' => ['required', 'string', 'min:3', 'max:500']],
            [],
            ['reason' => __('medicines.claims.reject_reason')],
        );

        $claim = MedicineClaim::query()->whereKey($id)->where('status', MedicineClaim::STATUS_PENDING)->first();

        if ($claim === null) {
            $this->cancelAction();

            return;
        }

        $claims->reject($claim, auth('admin')->user(), $this->reason);

        $this->cancelAction();
        $this->toastSuccess(__('medicines.claims.rejected'));
    }

    /**
     * Revoke pulls an approved supplier off the brand's public supplier list.
     *
     * The reason is OPTIONAL here (unlike reject): §6.3 gives revoke a nullable
     * `revoke_reason`, and an admin removing a supplier who has gone out of
     * business has nothing useful to type. Only an APPROVED claim is revocable —
     * "revoked" is a transition out of "approved", so applying it to a pending or
     * already-rejected row would invent a state the model does not have.
     */
    public function revoke(int $id, MedicineClaimService $claims): void
    {
        $this->assertMayModerate();

        $this->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $claim = MedicineClaim::query()->whereKey($id)->where('status', MedicineClaim::STATUS_APPROVED)->first();

        if ($claim === null) {
            $this->cancelAction();

            return;
        }

        $claims->revoke($claim, auth('admin')->user(), $this->reason === '' ? null : $this->reason);

        $this->cancelAction();
        $this->toastSuccess(__('medicines.claims.revoked'));
    }

    public function render(): View
    {
        $this->assertMayModerate();

        $query = MedicineClaim::query()
            ->with(['medicine:id,name,strength', 'ownPriceTier:id,key,label']);

        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');

            // `business_name` is the denormalized snapshot on the claim row, which
            // is what makes searching by business possible AT ALL from here: the
            // real name lives in whichever directory table the claim's source names
            // (NCDA runs the fork), and those are not joinable from one query.
            $query->where(fn ($q) => $q
                ->where('business_name', 'like', '%'.$escaped.'%')
                ->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', '%'.$escaped.'%')));
        }

        if (in_array($this->status, MedicineClaim::ALL_STATUSES, true)) {
            $query->where('status', $this->status);
        }

        return view('livewire.admin.medicines.claims-table', [
            'claims' => $query->orderByDesc('id')->paginate(20),
            'statuses' => MedicineClaim::ALL_STATUSES,
        ]);
    }

    private function assertMayModerate(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.moderate'),
            403
        );
    }
}
