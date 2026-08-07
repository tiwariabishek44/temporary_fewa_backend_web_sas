<?php

namespace App\Livewire\Admin\Professionals;

use App\Models\Professional;
use App\Models\ProfessionalCategory;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ProfessionalTable extends Component
{
    use WithPagination;

    #[Url(as: 'status', except: '')]
    public string $status = '';

    #[Url(as: 'category', except: '')]
    public string $categoryId = '';

    #[Url(as: 'q', except: '')]
    public string $q = '';

    public function updating(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = Professional::query()->with('category');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }
        if ($this->categoryId !== '') {
            $query->where('professional_category_id', (int) $this->categoryId);
        }
        if ($this->q !== '') {
            $query->search($this->q);
        }

        return view('livewire.admin.professionals.professional-table', [
            'professionals' => $query->orderByDesc('id')->paginate(20),
            'categories' => ProfessionalCategory::active()->get(),
        ])->layout('layouts.dashboard');
    }
}
