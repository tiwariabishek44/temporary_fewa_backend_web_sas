<?php

namespace App\Livewire\Admin\Membership;

use App\Models\MemberType;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

class MembershipPage extends Component
{
    #[Url(except: 'members')]
    public string $tab = 'members';

    /**
     * The currently selected member type (curated or registration). When set,
     * the core tab content is replaced by that type's view. Null = core tabs.
     */
    #[Url(except: null)]
    public ?int $selectedMemberTypeId = null;

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'membership.members.manage')
            || PermissionHelper::adminCan($admin, 'membership.requests.view')
            || PermissionHelper::adminCan($admin, 'membership.types.manage'),
            403
        );

        if ($tab && in_array($tab, $this->allowedTabs(), true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, $this->allowedTabs(), true)) {
            $this->tab = $tab;
            $this->selectedMemberTypeId = null;
        }
    }

    /**
     * Select a member type. The selected type's view replaces the core tab
     * content until cleared.
     */
    public function selectMemberType(int $memberTypeId): void
    {
        $exists = MemberType::query()
            ->active()
            ->whereKey($memberTypeId)
            ->exists();

        if ($exists) {
            $this->selectedMemberTypeId = $memberTypeId;
        }
    }

    /**
     * Clear the member-type selection and return to the core tabs.
     */
    public function clearMemberType(): void
    {
        $this->selectedMemberTypeId = null;
    }

    /** @return list<string> */
    private function allowedTabs(): array
    {
        return ['members', 'requests', 'types', 'registered'];
    }

    /**
     * Active member types for the "Member Types" dropdown, ordered.
     *
     * @return Collection<int, MemberType>
     */
    private function memberTypes(): Collection
    {
        return MemberType::query()->active()->ordered()->get();
    }

    public function render(): View
    {
        $memberTypes = $this->memberTypes();

        $selectedType = $this->selectedMemberTypeId
            ? $memberTypes->firstWhere('id', $this->selectedMemberTypeId)
            : null;

        return view('livewire.admin.membership.membership-page', [
            'memberTypes' => $memberTypes,
            'selectedType' => $selectedType,
        ])
            ->layout('layouts.dashboard', [
                'title' => __('membership.admin.members.title'),
            ]);
    }
}
