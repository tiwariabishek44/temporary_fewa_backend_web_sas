<?php

namespace App\Livewire\Superadmin\Modules;

use App\Models\ModuleOverride;
use App\Models\ModuleSector;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ModuleList extends Component
{
    public function toggleDefaultInstall(string $moduleKey): void
    {
        $module = ModuleRegistry::get($moduleKey);
        if (! $module) {
            return;
        }

        ModuleOverride::updateOrCreate(
            ['module_key' => $moduleKey],
            ['default_install' => ! $module->defaultInstall],
        );

        ModuleRegistry::flush();
    }

    public function render(): View
    {
        $sectorCounts = ModuleSector::selectRaw('module_key, count(*) as c')
            ->groupBy('module_key')
            ->pluck('c', 'module_key');

        $overriddenKeys = ModuleOverride::pluck('module_key')->all();

        return view('livewire.superadmin.modules.module-list', [
            'modules' => ModuleRegistry::all(),
            'sectorCounts' => $sectorCounts,
            'overriddenKeys' => $overriddenKeys,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Modules',
        ]);
    }
}
