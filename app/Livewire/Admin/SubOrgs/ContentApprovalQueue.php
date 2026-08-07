<?php

namespace App\Livewire\Admin\SubOrgs;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\News;
use App\Models\Notice;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Task 12 (Sub-Orgs SP1 Phase A): master-only approval queue for content a
 * suborg admin "submitted up" (share_scope = submitted_up), per §6.4's
 * approval flow -- `suborg_to_master = on_approval` means a master admin
 * must approve before the item becomes master-visible/broadcastable.
 *
 * Approve reassigns ownership to master (sub_org_id -> null) and sets
 * share_scope -> master_all -- the same state a master-authored broadcast
 * item is in -- so the item is picked up by SubOrgScope's "master rows"
 * branch for every sibling suborg whose module master_to_suborg policy
 * allows it (see ContentSharingGate::applyItemShareScope). Reject leaves
 * ownership with the submitting suborg and flips share_scope back to
 * suborg_private (hidden from siblings + no longer queued).
 *
 * Registered at /admin/sub-orgs/approvals, gated by module:suborgs +
 * admin.permission:suborgs.manage, plus the same isMasterAdmin() defense as
 * every other Sub-Orgs admin component.
 */
class ContentApprovalQueue extends Component
{
    use InteractsWithToasts;

    /**
     * Content model classes keyed by the module string used in queue
     * actions/URLs and matched against SubOrgSharingPolicy's module_key.
     * Only news + notices are wired through ContentSharingGate in Phase A
     * (see SharesContent's docblock) -- add future T1 content models here as
     * their gates come online.
     *
     * @var array<string, class-string<Model>>
     */
    private const MODULE_MODELS = [
        'news' => News::class,
        'notices' => Notice::class,
    ];

    public function mount(): void
    {
        $this->guardMasterOnly();
    }

    public function approve(string $module, int $id): void
    {
        $this->guardMasterOnly();

        $item = $this->findSubmittedItem($module, $id);

        $item->forceFill([
            'sub_org_id' => null,
            'share_scope' => $item::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ])->save();

        $this->toastSuccess(__('suborgs.approval_approved'));
    }

    public function reject(string $module, int $id): void
    {
        $this->guardMasterOnly();

        $item = $this->findSubmittedItem($module, $id);

        $item->forceFill([
            'share_scope' => $item::SHARE_SCOPE_SUBORG_PRIVATE,
        ])->save();

        $this->toastSuccess(__('suborgs.approval_rejected'));
    }

    public function render(): View
    {
        return view('livewire.admin.sub-orgs.content-approval-queue', [
            'items' => $this->pendingItems(),
        ])->layout('layouts.dashboard', ['title' => __('suborgs.approvals_title')]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function pendingItems(): Collection
    {
        $subOrgNames = SubOrg::query()->withoutGlobalScopes()->pluck('name_en', 'id');

        $items = collect();

        foreach (self::MODULE_MODELS as $module => $modelClass) {
            // Only queue modules whose suborg_to_master policy is currently
            // on_approval -- if a master admin later switches a module to
            // allow/deny, any stale submitted_up rows stop surfacing here.
            if (SubOrgSharingPolicy::mode($module, 'suborg_to_master') !== 'on_approval') {
                continue;
            }

            $modelClass::query()
                ->withoutGlobalScopes()
                ->where('share_scope', $modelClass::SHARE_SCOPE_SUBMITTED_UP)
                ->orderByDesc('created_at')
                ->get()
                ->each(function (Model $model) use ($items, $module, $subOrgNames): void {
                    $items->push([
                        'module' => $module,
                        'id' => $model->getKey(),
                        'title' => $model->title_en,
                        'sub_org_name' => $subOrgNames->get($model->sub_org_id, __('suborgs.unknown_suborg')),
                        'created_at' => $model->created_at,
                    ]);
                });
        }

        return $items->sortByDesc('created_at')->values();
    }

    private function findSubmittedItem(string $module, int $id): Model
    {
        abort_unless(array_key_exists($module, self::MODULE_MODELS), 404);

        $modelClass = self::MODULE_MODELS[$module];

        /** @var Model $item */
        $item = $modelClass::query()->withoutGlobalScopes()->findOrFail($id);

        // Defense-in-depth against a tampered payload targeting an item that
        // isn't (or is no longer) actually in the queue.
        abort_unless($item->share_scope === $item::SHARE_SCOPE_SUBMITTED_UP, 404);

        return $item;
    }

    private function guardMasterOnly(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'suborgs.manage'), 403);
        abort_unless((bool) auth('admin')->user()?->isMasterAdmin(), 403);
    }
}
