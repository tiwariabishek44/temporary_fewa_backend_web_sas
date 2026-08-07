<?php

namespace App\Livewire\Admin\SubOrgs;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\SubOrgSharingPolicy;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Task 10 (Sub-Orgs SP1 Phase A): master-only admin screen for the module x
 * direction sharing-policy matrix that ContentSharingGate resolves at read
 * time (docs/superpowers/specs/2026-07-03-sub-organizations-design.md §6.1).
 * The grid is seeded from config('suborgs.sharing_defaults') module keys x
 * SubOrgSharingPolicy::DIRECTIONS; each cell persists immediately on change
 * (no separate Save button), mirroring SubOrgTable's per-row immediate-persist
 * actions (toggleStatus/appointAdmin).
 *
 * Registered at /admin/sub-orgs/sharing, gated by module:suborgs +
 * admin.permission:suborgs.manage, plus the same isMasterAdmin() defense as
 * every other Sub-Orgs admin component (a suborg-scoped admin never manages
 * the sharing matrix even if a permission row is misassigned).
 */
class SharingPolicyPage extends Component
{
    use InteractsWithToasts;

    /**
     * Current effective mode per module/direction, keyed [module][direction].
     * Seeded in mount() from SubOrgSharingPolicy::mode() (the DB override
     * merged with the config('suborgs.sharing_defaults') fallback) so the
     * grid always reflects what ContentSharingGate will actually resolve.
     *
     * @var array<string, array<string, string>>
     */
    public array $modes = [];

    public function mount(): void
    {
        $this->guardMasterOnly();

        foreach ($this->modules() as $module) {
            foreach (SubOrgSharingPolicy::DIRECTIONS as $direction) {
                $this->modes[$module][$direction] = SubOrgSharingPolicy::mode($module, $direction);
            }
        }
    }

    /**
     * @return list<string>
     */
    public function modules(): array
    {
        return array_keys(config('suborgs.sharing_defaults', []));
    }

    /**
     * Persists one grid cell. Invalid module/direction/mode combinations
     * (only reachable via a tampered payload -- the view only ever emits
     * values from the known lists) are silently ignored rather than
     * aborting, since this is a single-cell update, not a full-page action.
     */
    public function updateMode(string $module, string $direction, string $mode): void
    {
        $this->guardMasterOnly();

        if (! in_array($module, $this->modules(), true)
            || ! in_array($direction, SubOrgSharingPolicy::DIRECTIONS, true)
            || ! in_array($mode, SubOrgSharingPolicy::MODES, true)) {
            return;
        }

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => $module, 'direction' => $direction],
            ['mode' => $mode]
        );

        $this->modes[$module][$direction] = $mode;

        $this->toastSuccess(__('suborgs.sharing_updated'));
    }

    public function render(): View
    {
        return view('livewire.admin.sub-orgs.sharing-policy-page')
            ->layout('layouts.dashboard', ['title' => __('suborgs.sharing_title')]);
    }

    private function guardMasterOnly(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'suborgs.manage'), 403);
        abort_unless((bool) auth('admin')->user()?->isMasterAdmin(), 403);
    }
}
