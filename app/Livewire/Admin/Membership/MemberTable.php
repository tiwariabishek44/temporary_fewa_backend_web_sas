<?php

namespace App\Livewire\Admin\Membership;

use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Support\Membership\MemberRosterQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class MemberTable extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public ?string $status = null;

    public ?int $membershipType = null;

    public ?string $expiringIn = null;

    public ?string $accountStatus = null;

    public bool $showImportModal = false;

    public ?string $importStatusMessage = null;

    public bool $showColumnPanel = false;

    /** @var array<string, bool> */
    public array $visibleColumns = [
        'member' => true,
        'type' => true,
        'status' => true,
        'term' => true,
        'documents' => true,
    ];

    /** @var array<int, bool> */
    public array $visibleDynamicColumns = [];

    public function mount(): void
    {
        //
    }

    public function toggleColumnPanel(): void
    {
        $this->showColumnPanel = ! $this->showColumnPanel;
    }

    public function closeColumnPanel(): void
    {
        $this->showColumnPanel = false;
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'membershipType', 'expiringIn', 'accountStatus'], true)) {
            $this->resetPage();
        }
    }

    public function updatedAccountStatus($value): void
    {
        if (! in_array($value, ['active', 'inactive'], true)) {
            $this->accountStatus = null;
        }
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'status',
            'membershipType',
            'expiringIn',
            'accountStatus',
        ]);

        $this->resetPage();
    }

    /**
     * OOM FIX — redirect to a streaming GET controller instead of returning the
     * CSV from this Livewire action. The members roster is the largest row set in
     * the app; Livewire 3 base64-buffers any file response an action returns into
     * the AJAX payload, so exporting a big tenant OOM'd the request. The controller
     * streams straight off a cursor(). Filters ride the query string.
     *
     * Return type MUST be `mixed`: inside a Livewire action redirect()->route()
     * returns Livewire's Redirector, not an Illuminate RedirectResponse.
     */
    public function export(): mixed
    {
        return redirect()->route('admin.membership.export.members', $this->filters());
    }

    public function openImportModal(): void
    {
        $this->showImportModal = true;
        $this->dispatch('openImportModal');
    }

    public function closeImportModal(): void
    {
        $this->showImportModal = false;
    }

    #[On('importQueued')]
    public function handleImportQueued(int $batchId): void
    {
        $this->importStatusMessage = __('membership.admin.members.import_queued', ['id' => $batchId]);
        $this->showImportModal = false;
    }

    public function render(): View
    {
        $enabledDynamicFieldIds = collect($this->visibleDynamicColumns)
            ->filter()
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->all();

        $query = MemberRosterQuery::build($this->filters());

        if (! empty($enabledDynamicFieldIds)) {
            $query->with(['latestMembershipRequest.fieldValues' => function ($q) use ($enabledDynamicFieldIds) {
                $q->whereIn('registration_field_id', $enabledDynamicFieldIds);
            }]);
        }

        $members = $query->paginate(10);

        $registrationFields = RegistrationField::where('is_active', true)
            ->orderBy('order_index')
            ->get();

        return view('livewire.admin.membership.member-table', [
            'members' => $members,
            'membershipTypes' => MembershipType::ordered()->get(),
            'registrationFields' => $registrationFields,
            'enabledDynamicFieldIds' => $enabledDynamicFieldIds,
            'statusOptions' => [
                'pending' => __('membership.status.pending'),
                'active' => __('membership.status.active'),
                'expired' => __('membership.status.expired'),
                'suspended' => __('membership.status.suspended'),
            ],
            'expiringOptions' => [
                '7' => __('membership.admin.members.filters.expiring_in', ['days' => 7]),
                '14' => __('membership.admin.members.filters.expiring_in', ['days' => 14]),
                '30' => __('membership.admin.members.filters.expiring_in', ['days' => 30]),
            ],
            'accountStatusOptions' => [
                null => __('membership.admin.members.filters.account_all'),
                'active' => __('membership.admin.members.filters.account_active'),
                'inactive' => __('membership.admin.members.filters.account_inactive'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        return [
            'search' => $this->search,
            'status' => $this->status,
            'membership_type' => $this->membershipType,
            'expiring_in' => $this->expiringIn,
            'account_status' => $this->accountStatus,
        ];
    }
}
