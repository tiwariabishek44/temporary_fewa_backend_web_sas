<?php

namespace App\Livewire\Admin\SubOrgs;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminUser;
use App\Models\SubOrg;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Task 11 (Sub-Organizations P0): master-only list of a tenant's
 * sub-organizations — search, suspend/activate, and appoint (or unassign) a
 * suborg admin by setting `admin_users.sub_org_id`.
 *
 * Registered at `/admin/sub-orgs`, gated by `module:suborgs` +
 * `admin.permission:suborgs.manage`. `SubOrg` carries no global scope of its
 * own (see SubOrgObserver's docblock), so `withoutGlobalScopes()` here is
 * defensive future-proofing, not a workaround for an existing scope.
 */
class SubOrgTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    /**
     * Pending "appoint admin" selection per row, keyed by sub_org_id — the
     * admin_users.id chosen in that row's <select>, as a string (Livewire
     * binds select values as strings) or '' when nothing is chosen yet.
     *
     * @var array<int, string>
     */
    public array $appointSelection = [];

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        $this->guardMasterOnly();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function toggleStatus(int $subOrgId): void
    {
        $this->guardMasterOnly();

        $subOrg = SubOrg::query()->withoutGlobalScopes()->findOrFail($subOrgId);
        $subOrg->status = $subOrg->isActive() ? SubOrg::STATUS_SUSPENDED : SubOrg::STATUS_ACTIVE;
        $subOrg->save();

        $this->toastSuccess($subOrg->isActive()
            ? __('suborgs.activated', ['name' => $subOrg->name_en])
            : __('suborgs.suspended_toast', ['name' => $subOrg->name_en]));
    }

    /**
     * Appoint the admin selected in this row's picker to the given suborg.
     * Only master admins (sub_org_id null) are offered as candidates (see
     * eligibleAdmins()) — reassigning an already-scoped suborg admin between
     * suborgs is out of scope for P0.
     */
    public function appointAdmin(int $subOrgId): void
    {
        $this->guardMasterOnly();

        $selected = $this->appointSelection[$subOrgId] ?? '';
        if ($selected === '') {
            return;
        }

        $adminId = (int) $selected;

        // Never let this screen demote the acting admin out of master scope —
        // that would lock them out of this very page mid-action.
        if ($adminId === (int) auth('admin')->id()) {
            $this->toastWarning(__('suborgs.cannot_appoint_self'));

            return;
        }

        $subOrg = SubOrg::query()->withoutGlobalScopes()->findOrFail($subOrgId);
        // Re-filter is_active here (not just in render()'s candidate dropdown)
        // as defense-in-depth against a tampered payload targeting an admin
        // who was deactivated after the dropdown was rendered.
        $admin = AdminUser::query()->whereNull('sub_org_id')->where('is_active', true)->findOrFail($adminId);
        $admin->update(['sub_org_id' => $subOrg->id]);

        unset($this->appointSelection[$subOrgId]);

        $this->toastSuccess(__('suborgs.admin_appointed', ['admin' => $admin->name, 'suborg' => $subOrg->name_en]));
    }

    public function unassignAdmin(int $adminId): void
    {
        $this->guardMasterOnly();

        $admin = AdminUser::query()->whereNotNull('sub_org_id')->findOrFail($adminId);
        $admin->update(['sub_org_id' => null]);

        $this->toastSuccess(__('suborgs.admin_unassigned', ['admin' => $admin->name]));
    }

    public function render(): View
    {
        $subOrgs = SubOrg::query()
            ->withoutGlobalScopes()
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';
                $query->where(function ($q) use ($term): void {
                    $q->where('name_en', 'like', $term)
                        ->orWhere('name_ne', 'like', $term)
                        ->orWhere('slug', 'like', $term);
                });
            })
            ->orderBy('name_en')
            ->paginate(15);

        $admins = AdminUser::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'sub_org_id']);

        return view('livewire.admin.sub-orgs.sub-org-table', [
            'subOrgs' => $subOrgs,
            'eligibleAdmins' => $admins->whereNull('sub_org_id')->values(),
            'assignedAdminsBySubOrg' => $admins->whereNotNull('sub_org_id')->groupBy('sub_org_id'),
        ])->layout('layouts.dashboard', ['title' => __('suborgs.title')]);
    }

    private function guardMasterOnly(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'suborgs.manage'), 403);
        abort_unless((bool) auth('admin')->user()?->isMasterAdmin(), 403);
    }
}
