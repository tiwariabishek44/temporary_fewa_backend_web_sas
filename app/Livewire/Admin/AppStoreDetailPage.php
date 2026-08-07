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
use App\Support\Modules\Module;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class AppStoreDetailPage extends Component
{
    use InteractsWithToasts;

    public string $moduleKey = '';

    public bool $showConfirm = false;

    public string $confirmAction = '';

    public function mount(string $module): void
    {
        $entry = ModuleRegistry::get($module);
        if ($entry === null) {
            abort(404);
        }
        if ($entry->onlyTenants !== [] && ! in_array(tenant()?->slug, $entry->onlyTenants, true)) {
            abort(404);
        }
        // Denylist (`exclude_tenants`): the App Store LIST already hides this
        // module via ModuleRegistry::forSector(), but the DETAIL page is directly
        // reachable by URL/bookmark, so an excluded tenant must 404 here too —
        // otherwise it could still reach the install button for a module it may
        // never hold. Mirrors the only_tenants guard above (its inverse).
        if ($entry->excludesTenant(tenant()?->slug)) {
            abort(404);
        }
        $this->moduleKey = $module;
    }

    /**
     * Resolve the manifest entry for this page from the registry. Returns
     * the canonical Module value-object — the view reads strongly-typed
     * fields off it (key, name, description, icon, color, category,
     * version) instead of an ad-hoc array.
     */
    public function getModuleProperty(): Module
    {
        $entry = ModuleRegistry::get($this->moduleKey);
        if ($entry === null) {
            abort(404);
        }
        if ($entry->onlyTenants !== [] && ! in_array(tenant()?->slug, $entry->onlyTenants, true)) {
            abort(404);
        }
        // Defense-in-depth: render() reaches the page through this property, not
        // mount(), so the denylist guard must be re-applied here too — the same
        // reason the only_tenants check is duplicated above.
        if ($entry->excludesTenant(tenant()?->slug)) {
            abort(404);
        }

        return $entry;
    }

    public function getInstalledProperty(): bool
    {
        $tenant = tenant();
        if (! $tenant instanceof Tenant) {
            return false;
        }

        return TenantModule::where('tenant_id', $tenant->id)
            ->where('module_key', $this->moduleKey)
            ->where('is_installed', true)
            ->exists();
    }

    public function confirmToggle(string $action): void
    {
        $this->showConfirm = true;
        $this->confirmAction = $action;
    }

    public function cancelToggle(): void
    {
        $this->showConfirm = false;
        $this->confirmAction = '';
    }

    public function toggle(): void
    {
        $action = $this->confirmAction;
        $this->showConfirm = false;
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
                $service->setInstalled($tenant, $this->moduleKey, true, $adminId);
                $this->toastSuccess(__('Module installed successfully.'));
            } else {
                $service->setInstalled($tenant, $this->moduleKey, false, $adminId);
                $this->toastSuccess(__('Module uninstalled successfully.'));
            }
        } catch (MissingDependenciesException $e) {
            $this->dispatch('show-deps-modal', moduleKey: $this->moduleKey, missing: $e->missing);
        } catch (HasDependentsException $e) {
            $this->dispatch('show-dependents-modal', moduleKey: $this->moduleKey, dependents: $e->dependents);
        } catch (SectorDoesNotAllowException $e) {
            $this->toastError(__('This module is not available for your organization.'));
        } catch (TenantExcludedException $e) {
            // Denylist refusal (`exclude_tenants`) — same clean toast as the
            // only_tenants/sector refusal above, never an uncaught 500.
            $this->toastError(__('This module is not available for your organization.'));
        }
    }

    public function render(): View
    {
        $module = $this->module;

        return view('livewire.admin.app-store-detail-page', [
            'module' => $module,
            'installed' => $this->installed,
        ])->layout('layouts.dashboard', [
            'title' => $module->name.' — '.__('App Store'),
        ]);
    }
}
