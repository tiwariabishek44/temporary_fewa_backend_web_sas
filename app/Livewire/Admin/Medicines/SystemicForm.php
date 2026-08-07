<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Systemic;
use App\Services\Medicines\SystemicService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Validate;
use Livewire\Component;

class SystemicForm extends Component
{
    use InteractsWithToasts;

    public ?int $systemicId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('nullable|integer|exists:systemics,id')]
    public ?int $parent_id = null;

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
            $s = Systemic::query()->findOrFail($id);
            $this->systemicId = $s->id;
            $this->fill($s->only(['name', 'parent_id', 'is_active', 'sort_order']));
        }
    }

    public function save(SystemicService $svc): void
    {
        $data = $this->validate() + ['is_active' => $this->is_active];

        if ($this->systemicId) {
            $svc->update(Systemic::query()->findOrFail($this->systemicId), $data);
            $this->toastSuccess('Systemic updated.');
        } else {
            $s = $svc->create($data);
            $this->systemicId = $s->id;
            $this->toastSuccess('Systemic created.');
        }

        $this->redirect(route('admin.medicines.systemics.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.medicines.systemic-form', [
            'candidates' => Systemic::query()
                ->where('id', '!=', $this->systemicId ?? 0)
                ->orderBy('name')->get(['id', 'name']),
        ])->layout('layouts.dashboard');
    }
}
