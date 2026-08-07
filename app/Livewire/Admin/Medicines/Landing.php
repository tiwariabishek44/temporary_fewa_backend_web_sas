<?php

namespace App\Livewire\Admin\Medicines;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use Livewire\Component;

class Landing extends Component
{
    public function render()
    {
        return view('livewire.admin.medicines.landing', [
            'counts' => [
                'medicines' => Medicine::query()->count(),
                'generics'  => Generic::query()->count(),
                'companies' => Company::query()->count(),
            ],
            'recent' => Medicine::query()->latest('updated_at')->limit(5)->get(),
        ])->layout('layouts.dashboard');
    }
}
