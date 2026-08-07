<?php

namespace App\Livewire\Admin\Professionals;

use App\Models\Professional;
use App\Services\Professionals\ProfessionalApprovalService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class ProfessionalShow extends Component
{
    public Professional $professional;

    #[Validate('required|string|max:1000')]
    public string $rejectionReason = '';

    public bool $showReject = false;

    public function mount(int $id): void
    {
        $this->professional = Professional::query()->with(['category', 'user', 'approver'])->findOrFail($id);
    }

    public function approve(ProfessionalApprovalService $svc): void
    {
        abort_unless(auth('admin')->user()?->hasPermission('professionals.approve'), 403);
        $svc->approve($this->professional, auth('admin')->user());
        $this->professional->refresh();
        session()->flash('toast', 'Approved');
    }

    public function reject(ProfessionalApprovalService $svc): void
    {
        abort_unless(auth('admin')->user()?->hasPermission('professionals.approve'), 403);
        $this->validate();
        $svc->reject($this->professional, auth('admin')->user(), $this->rejectionReason);
        $this->professional->refresh();
        $this->showReject = false;
        $this->rejectionReason = '';
        session()->flash('toast', 'Rejected');
    }

    public function render()
    {
        return view('livewire.admin.professionals.professional-show')->layout('layouts.dashboard');
    }
}
