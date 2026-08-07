<?php

namespace App\Livewire\Admin\Membership;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class RegisteredUserTable extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public ?string $applicationStatus = null;

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'applicationStatus'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'applicationStatus']);
        $this->resetPage();
    }

    /**
     * OOM FIX — redirect to a streaming GET controller instead of returning the
     * CSV from this Livewire action (Livewire 3 base64-buffers a returned file
     * response into the AJAX payload). The controller streams off a cursor().
     * Return type MUST be `mixed`: redirect() is rebound to Livewire's Redirector.
     */
    public function export(): mixed
    {
        return redirect()->route('admin.membership.export.registered-users', [
            'search' => $this->search,
            'application_status' => $this->applicationStatus,
        ]);
    }

    public function render(): View
    {
        $users = $this->buildQuery()->paginate(10);

        return view('livewire.admin.membership.registered-user-table', [
            'users' => $users,
            'applicationStatusOptions' => [
                '' => __('membership.admin.registered_users.filters.all'),
                'never_applied' => __('membership.admin.registered_users.filters.never_applied'),
                'pending' => __('membership.admin.registered_users.filters.pending'),
                'rejected' => __('membership.admin.registered_users.filters.rejected'),
            ],
        ]);
    }

    private function buildQuery()
    {
        return User::query()
            ->where('is_member', false)
            ->when($this->search, function ($query, $search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($this->applicationStatus === 'never_applied', function ($query): void {
                $query->whereNull('membership_application_status');
            })
            ->when($this->applicationStatus && $this->applicationStatus !== 'never_applied', function ($query): void {
                $query->where('membership_application_status', $this->applicationStatus);
            })
            ->latest('registered_at');
    }
}
