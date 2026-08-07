<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Modules\Exceptions\HasDependentsException;
use App\Services\Modules\Exceptions\MissingDependenciesException;
use App\Services\Modules\Exceptions\SectorDoesNotAllowException;
use App\Services\Modules\Exceptions\TenantExcludedException;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class AppStorePage extends Component
{
    use InteractsWithToasts;

    public ?string $confirmingModule = null;

    public string $confirmAction = '';

    /**
     * Visible modules for this tenant: scoped by sector, overlaid with
     * install state. Sector is the access gate — modules outside the
     * sector are not listed here (superadmin manages sector membership).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getModulesProperty(): array
    {
        $tenant = tenant();
        $sectorKey = $tenant?->sector?->key ?? 'generic';
        $modules = ModuleRegistry::forSector($sectorKey, $tenant?->slug);

        $installedKeys = $tenant instanceof Tenant
            ? TenantModule::where('tenant_id', $tenant->id)
                ->where('is_installed', true)
                ->pluck('module_key')->all()
            : [];

        return $modules->map(function ($module) use ($installedKeys) {
            return [
                'module' => $module,
                'key' => $module->key,
                'name' => $module->name,
                'description' => $module->description,
                'icon' => $module->icon,
                'color' => $module->color,
                'category' => $module->category,
                'installed' => in_array($module->key, $installedKeys, true),
            ];
        })->values()->all();
    }

    public function confirmToggle(string $moduleKey, string $action): void
    {
        $this->confirmingModule = $moduleKey;
        $this->confirmAction = $action;
    }

    public function cancelToggle(): void
    {
        $this->confirmingModule = null;
        $this->confirmAction = '';
    }

    public function toggle(): void
    {
        if (! $this->confirmingModule) {
            return;
        }

        $key = $this->confirmingModule;
        $action = $this->confirmAction;
        $this->confirmingModule = null;
        $this->confirmAction = '';

        $tenant = tenant();
        if (! $tenant instanceof Tenant) {
            $this->toastError(__('Tenant context unavailable.'));

            return;
        }

        $service = app(ModuleStateService::class);
        $adminId = auth('admin')->id();

        try {
            if ($action === 'install') {
                $service->setInstalled($tenant, $key, true, $adminId);
                $this->toastSuccess(__('Module installed successfully.'));
            } else {
                $service->setInstalled($tenant, $key, false, $adminId);
                $this->toastSuccess(__('Module uninstalled successfully.'));
            }
        } catch (MissingDependenciesException $e) {
            $this->dispatch('show-deps-modal', moduleKey: $key, missing: $e->missing);
        } catch (HasDependentsException $e) {
            $this->dispatch('show-dependents-modal', moduleKey: $key, dependents: $e->dependents);
        } catch (SectorDoesNotAllowException $e) {
            $this->toastError(__('This module is not available for your organization.'));
        } catch (TenantExcludedException $e) {
            // Denylist refusal (`exclude_tenants`) — same clean toast as the
            // sector refusal above, never an uncaught 500.
            $this->toastError(__('This module is not available for your organization.'));
        }
    }

    public function render(): View
    {
        return view('livewire.admin.app-store-page', [
            'modules' => $this->modules,
        ])->layout('layouts.dashboard', [
            'title' => __('App Store'),
        ]);
    }
}
