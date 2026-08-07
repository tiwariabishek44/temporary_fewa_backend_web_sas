<?php

namespace App\Livewire\Admin\Chat;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Chat;
use App\Models\District;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Province;
use App\Services\Chat\ChatService;
use App\Services\Chat\ChatSettingsHelper;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Component;
use Livewire\WithPagination;

class ChatDashboard extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    /** Max candidate members surfaced in the picker. */
    private const MEMBER_PICKER_LIMIT = 50;

    public string $search = '';

    public string $typeFilter = 'all';

    // --- Create-group modal state ------------------------------------------
    public bool $showCreateModal = false;

    public string $groupName = '';

    public string $groupDescription = '';

    // Member-picker filters (real schema fields only — no gender).
    public string $memberSearch = '';

    public string $filterStatus = '';

    public string $filterMembershipType = '';

    public string $filterProvince = '';

    public string $filterDistrict = '';

    /** @var array<int, int> user ids of the members selected as participants */
    public array $selectedParticipantIds = [];

    protected string $paginationTheme = 'tailwind';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingTypeFilter(): void
    {
        $this->resetPage();
    }

    /**
     * A province change invalidates a district selected under the old province.
     */
    public function updatedFilterProvince(): void
    {
        $this->filterDistrict = '';
    }

    /**
     * Open the create-group modal. Only meaningful when group chats are enabled;
     * the trigger is hidden in that case, but we guard defensively here too.
     */
    public function openCreateModal(): void
    {
        $this->authorizeManage();

        if (! ChatSettingsHelper::isGroupEnabled()) {
            return;
        }

        $this->resetCreateForm();
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
        $this->resetCreateForm();
    }

    /**
     * Toggle a member (by user id) in/out of the selected participant set.
     */
    public function toggleParticipant(int $userId): void
    {
        if (in_array($userId, $this->selectedParticipantIds, true)) {
            $this->selectedParticipantIds = array_values(
                array_filter($this->selectedParticipantIds, fn (int $id): bool => $id !== $userId)
            );

            return;
        }

        $this->selectedParticipantIds[] = $userId;
    }

    /**
     * Create an admin-owned group chat via the service layer. The creating admin
     * becomes ROLE_OWNER (service behaviour); selected members join as members.
     * No max-member cap is enforced for admin-created groups (product decision).
     */
    public function createGroup(ChatService $chats): mixed
    {
        $this->authorizeManage();

        if (! ChatSettingsHelper::isGroupEnabled()) {
            $this->toastError(__('chat.messages.chat_type_disabled'));

            return null;
        }

        $validated = $this->validate([
            'groupName' => ['required', 'string', 'max:255'],
            'groupDescription' => ['nullable', 'string', 'max:1000'],
            'selectedParticipantIds' => ['required', 'array', 'min:1'],
            'selectedParticipantIds.*' => ['integer'],
        ], [], [
            'groupName' => __('chat.fields.group_name'),
            'selectedParticipantIds' => __('chat.create_group.participants'),
        ]);

        $chat = $chats->createGroup(auth('admin')->user(), [
            'name' => $validated['groupName'],
            'description' => $validated['groupDescription'] ?? null,
            'participant_ids' => $this->selectedParticipantIds,
            'participant_type' => 'user',
        ]);

        $this->showCreateModal = false;
        $this->resetCreateForm();

        $this->toastSuccess(__('chat.messages.group_created'));

        return $this->redirectRoute('admin.chats.show', $chat, navigate: true);
    }

    public function render(): View
    {
        $groupsEnabled = ChatSettingsHelper::isGroupEnabled();
        $pickerOpen = $groupsEnabled && $this->showCreateModal;

        $chats = Chat::query()
            ->with(['activeParticipants.user:id,name', 'activeParticipants.adminUser:id,name', 'latestMessage'])
            ->when($this->search !== '', function (Builder $query): void {
                $query->where(function (Builder $q): void {
                    $q->where('name', 'like', "%{$this->search}%")
                        ->orWhereHas('activeParticipants.user', function (Builder $pq): void {
                            $pq->where('name', 'like', "%{$this->search}%");
                        })
                        ->orWhereHas('activeParticipants.adminUser', function (Builder $pq): void {
                            $pq->where('name', 'like', "%{$this->search}%");
                        });
                });
            })
            ->when($this->typeFilter !== 'all', fn (Builder $q) => $q->where('type', $this->typeFilter))
            ->latest('last_message_at')
            ->paginate(20);

        return view('livewire.admin.chat.chat-dashboard', [
            'chats' => $chats,
            'groupsEnabled' => $groupsEnabled,
            'candidateMembers' => $pickerOpen ? $this->candidateMembers() : collect(),
            'membershipTypes' => $pickerOpen ? $this->membershipTypeOptions() : collect(),
            'provinces' => $pickerOpen ? $this->provinceOptions() : collect(),
            'districts' => $pickerOpen ? $this->districtOptions() : collect(),
        ])->layout('layouts.dashboard', [
            'title' => __('chat.page.dashboard_heading'),
        ]);
    }

    /**
     * Candidate members for the picker, filtered by the modal's real-schema
     * filters. The checkbox list is keyed by each member's user id — the
     * participant id ChatService stores with participant_type='user'.
     *
     * @return Collection<int, Member>
     */
    private function candidateMembers(): Collection
    {
        return Member::query()
            ->with('user:id,name,email,phone')
            ->whereHas('user') // guard against orphaned member rows
            ->when($this->memberSearch !== '', function (Builder $q): void {
                $term = '%'.$this->memberSearch.'%';
                $q->where(function (Builder $inner) use ($term): void {
                    $inner->where('member_code', 'like', $term)
                        ->orWhereHas('user', function (Builder $u) use ($term): void {
                            $u->where('name', 'like', $term)
                                ->orWhere('email', 'like', $term)
                                ->orWhere('phone', 'like', $term);
                        });
                });
            })
            ->when($this->filterStatus === 'active', fn (Builder $q) => $q->where('is_active', true)->whereNull('suspended_at'))
            ->when($this->filterStatus === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when($this->filterStatus === 'suspended', fn (Builder $q) => $q->whereNotNull('suspended_at'))
            ->when($this->filterMembershipType !== '', fn (Builder $q) => $q->where('membership_type_id', $this->filterMembershipType))
            ->when($this->filterProvince !== '', fn (Builder $q) => $q->where('province_id', $this->filterProvince))
            ->when($this->filterDistrict !== '', fn (Builder $q) => $q->where('district_id', $this->filterDistrict))
            ->orderByDesc('is_active')
            ->limit(self::MEMBER_PICKER_LIMIT)
            ->get()
            ->sortBy(fn (Member $member): string => (string) $member->user?->name)
            ->values();
    }

    /**
     * @return Collection<int, MembershipType>
     */
    private function membershipTypeOptions(): Collection
    {
        return MembershipType::query()
            ->where('is_active', true)
            ->orderBy('order_index')
            ->get(['id', 'name_en', 'name_ne', 'name']);
    }

    /**
     * @return Collection<int, Province>
     */
    private function provinceOptions(): Collection
    {
        return Province::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name_en', 'name_ne', 'name']);
    }

    /**
     * Districts for the selected province (empty until a province is chosen).
     *
     * @return Collection<int, District>
     */
    private function districtOptions(): Collection
    {
        if ($this->filterProvince === '') {
            return collect();
        }

        return District::query()
            ->where('is_active', true)
            ->where('province_id', $this->filterProvince)
            ->orderBy('name_en')
            ->get(['id', 'province_id', 'name_en', 'name_ne', 'name']);
    }

    private function resetCreateForm(): void
    {
        $this->reset([
            'groupName',
            'groupDescription',
            'memberSearch',
            'filterStatus',
            'filterMembershipType',
            'filterProvince',
            'filterDistrict',
            'selectedParticipantIds',
        ]);
        $this->resetValidation();
    }

    private function authorizeManage(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'chats.manage'),
            403
        );
    }
}
