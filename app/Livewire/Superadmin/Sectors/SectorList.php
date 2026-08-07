<?php

namespace App\Livewire\Superadmin\Sectors;

use App\Models\Sector;
use App\Support\Sectors\SectorIcons;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SectorList extends Component
{
    public string $newKey = '';

    public string $newName = '';

    public ?string $newIcon = null;

    public function mount(): void
    {
        $this->newIcon = SectorIcons::default();
    }

    public function createSector(): void
    {
        $this->validate([
            'newKey' => 'required|string|max:64|unique:central.sectors,key',
            'newName' => 'required|string|max:255',
            'newIcon' => 'nullable|string|max:64',
        ]);

        Sector::create([
            'key' => $this->newKey,
            'name' => $this->newName,
            'icon' => $this->newIcon,
            'is_active' => true,
            'sort_order' => ((int) Sector::max('sort_order')) + 10,
        ]);

        $this->reset(['newKey', 'newName']);
        $this->newIcon = SectorIcons::default();
    }

    public function render(): View
    {
        return view('livewire.superadmin.sectors.sector-list', [
            'sectors' => Sector::orderBy('sort_order')
                ->withCount(['tenants', 'moduleSectors'])
                ->get(),
            'iconCatalog' => SectorIcons::catalog(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Sectors',
        ]);
    }
}
