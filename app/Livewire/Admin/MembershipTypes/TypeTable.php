<?php

namespace App\Livewire\Admin\MembershipTypes;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MembershipType;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class TypeTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public ?string $status = null;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        //
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function toggleActive(int $typeId): void
    {
        $type = MembershipType::query()->findOrFail($typeId);
        $type->is_active = ! $type->is_active;
        $type->save();

        $this->toastSuccess(__('membership.admin.types.toggled'));
    }

    public function render(): View
    {
        $types = MembershipType::query()
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('name_en', 'like', '%'.$this->search.'%')
                        ->orWhere('name_ne', 'like', '%'.$this->search.'%')
                        ->orWhere('code_numeric', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('order_index')
            ->orderBy('name_en')
            ->paginate(10);

        return view('livewire.admin.membership-types.type-table', [
            'types' => $types,
        ]);
    }
}
