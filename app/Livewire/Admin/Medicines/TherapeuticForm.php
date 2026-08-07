<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Services\Medicines\TherapeuticService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Validate;
use Livewire\Component;

class TherapeuticForm extends Component
{
    use InteractsWithToasts;

    public ?int $therapeuticId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|integer|exists:systemics,id')]
    public ?int $systemic_id = null;

    public bool $is_active = true;

    #[Validate('integer|min:0')]
    public int $sort_order = 0;

    public function mount(?int $id = null): void
    {
        // Independent gate — mirrors the sibling Table components. The route
        // middleware today keeps unpermitted admins out, but that does not run
        // when this full-page form is mounted from another surface, so it must
        // refuse on its own.
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.manage'),
            403
        );

        if ($id) {
            $t = Therapeutic::query()->findOrFail($id);
            $this->therapeuticId = $t->id;
            $this->fill($t->only(['name', 'systemic_id', 'is_active', 'sort_order']));
        }
    }

    public function save(TherapeuticService $svc): void
    {
        $data = $this->validate() + ['is_active' => $this->is_active];

        if ($this->therapeuticId) {
            $svc->update(Therapeutic::query()->findOrFail($this->therapeuticId), $data);
            $this->toastSuccess('Therapeutic updated.');
        } else {
            $t = $svc->create($data);
            $this->therapeuticId = $t->id;
            $this->toastSuccess('Therapeutic created.');
        }

        $this->redirect(route('admin.medicines.therapeutics.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.medicines.therapeutic-form', [
            'systemics' => Systemic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ])->layout('layouts.dashboard');
    }
}
