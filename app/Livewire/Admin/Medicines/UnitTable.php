<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\GuardsRestrictedDeletes;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MedicinePrice;
use App\Models\Unit;
use App\Services\Medicines\UnitService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin list of `units`. Replaces MedicineFormLookupTable + PackSizeTable,
 * which retired with their tables.
 *
 * The delete guard counts referencing `medicine_prices` rows whose owning
 * medicine is LIVE. UnitService::delete() soft-deletes the unit (Unit uses
 * SoftDeletes), so the `unit_id` restrictOnDelete FK never fires on the admin
 * path — the parent row is never removed. Counting price rows owned by
 * SOFT-DELETED (invisible) medicines would wrongly block the unit with a false
 * "in use" toast, so the pre-count filters to live medicines via
 * whereHas('medicine') to match what the admin sees. Layer 2 of the guard (the
 * FK QueryException catch) stays as a safety net for any hypothetical future
 * hard-delete path.
 */
class UnitTable extends Component
{
    use GuardsRestrictedDeletes;
    use InteractsWithToasts;
    use WithPagination;

    /**
     * Independent gate — same layer-3 guard every sibling Table carries (see
     * Tests\Feature\Admin\Medicines\ComponentPermissionGuardsTest). UnitTable was
     * the one Table that never got one, because until now NOTHING rendered it:
     * its slot (Brands → Units & Tiers) pointed at the unbuilt `units-tiers-panel`,
     * so the missing guard was latent rather than exploitable. The fallback that
     * makes the slot render is exactly the change that would have turned it live.
     */
    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.manage'),
            403
        );
    }

    public function delete(int $id, UnitService $svc): void
    {
        $unit = Unit::query()->findOrFail($id);

        $this->deleteLookupGuarded(
            label: $unit->name,
            referenceCount: fn () => MedicinePrice::whereHas('medicine')->where('unit_id', $unit->id)->count(),
            delete: fn () => $svc->delete($unit),
            onSuccess: fn () => $this->toastSuccess('Unit deleted.'),
        );
    }

    public function render()
    {
        return view('livewire.admin.medicines.unit-table', [
            'units' => Unit::query()->ordered()->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
