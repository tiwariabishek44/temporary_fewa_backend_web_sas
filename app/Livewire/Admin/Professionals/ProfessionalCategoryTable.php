<?php

namespace App\Livewire\Admin\Professionals;

use App\Models\ProfessionalCategory;
use Livewire\Component;

class ProfessionalCategoryTable extends Component
{
    public function render()
    {
        return view('livewire.admin.professionals.professional-category-table', [
            'categories' => ProfessionalCategory::query()->orderBy('position')->get(),
        ])->layout('layouts.dashboard');
    }
}
