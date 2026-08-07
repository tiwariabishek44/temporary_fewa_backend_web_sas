<?php

namespace App\Livewire\Superadmin\Sectors;

use App\Models\ModuleSector;
use App\Models\Sector;
use App\Support\Modules\ModuleRegistry;
use App\Support\Sectors\SectorIcons;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class SectorEdit extends Component
{
    public Sector $sector;

    public string $name = '';

    public string $key = '';

    public ?string $icon = null;

    public ?string $description = null;

    public bool $is_active = true;

    public function mount(Sector $sector): void
    {
        $this->sector = $sector;
        $this->name = $sector->name;
        $this->key = $sector->key;
        $this->icon = $sector->icon;
        $this->description = $sector->description;
        $this->is_active = (bool) $sector->is_active;
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'key' => ['required', 'string', 'max:64', Rule::unique('central.sectors', 'key')->ignore($this->sector->id)],
            'icon' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $this->sector->update($this->only([
            'name', 'key', 'icon', 'description', 'is_active',
        ]));
    }

    public function toggleModule(string $moduleKey): void
    {
        $module = ModuleRegistry::get($moduleKey);

        if ($module === null) {
            $this->addError('module', "Module '{$moduleKey}' is not in the manifest.");

            return;
        }

        $existing = ModuleSector::where('sector_id', $this->sector->id)
            ->where('module_key', $moduleKey)
            ->first();

        // Detaching is always allowed — including cleanup of a stray pivot row
        // for a tenant-locked module that predates the lock.
        if ($existing) {
            $existing->delete();

            return;
        }

        // A tenant-locked module (`only_tenants`) must never be attached to a
        // sector: that pivot row is exactly what would leak the module into
        // every tenant in the sector. Refuse new attachments outright.
        if ($module->onlyTenants !== []) {
            $this->addError('module', "Module '{$moduleKey}' is locked to tenant(s): ".implode(', ', $module->onlyTenants).'. It cannot be attached to a sector.');

            return;
        }

        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => $moduleKey,
            'sort_order' => ((int) ModuleSector::where('sector_id', $this->sector->id)->max('sort_order')) + 10,
        ]);
    }

    public function render(): View
    {
        $attachedKeys = ModuleSector::where('sector_id', $this->sector->id)
            ->pluck('module_key')
            ->all();

        $modules = ModuleRegistry::all();

        // Tenant-locked modules cannot be attached to a sector (toggleModule
        // refuses); expose the lock so the blade can disable the checkbox and
        // label which tenant(s) each locked module belongs to.
        $lockedTenantsByKey = $modules
            ->filter(fn ($m) => $m->onlyTenants !== [])
            ->mapWithKeys(fn ($m) => [$m->key => $m->onlyTenants])
            ->all();

        return view('livewire.superadmin.sectors.sector-edit', [
            'modules' => $modules,
            'attachedKeys' => $attachedKeys,
            'lockedTenantsByKey' => $lockedTenantsByKey,
            'iconCatalog' => SectorIcons::catalog(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Edit Sector: '.$this->sector->name,
        ]);
    }
}
