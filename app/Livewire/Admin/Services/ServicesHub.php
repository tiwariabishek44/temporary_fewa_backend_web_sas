<?php

namespace App\Livewire\Admin\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Services admin landing — a 3-card hub behind the single "Services" sidebar
 * item. Card 1 → the services list (admin.services.manage), Card 2 → Categories,
 * Card 3 → Custom Fields. Each card shows a live count and is only linkable when
 * the admin holds that area's manage permission.
 *
 * See docs/superpowers/specs/2026-06-21-services-public-and-admin-hub-design.md.
 */
class ServicesHub extends Component
{
    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.view')) {
            abort(403);
        }
    }

    public function render(): View
    {
        $admin = auth('admin')->user();

        return view('livewire.admin.services.services-hub', [
            'servicesCount' => Service::query()->count(),
            'categoriesCount' => ServiceCategory::query()->count(),
            'fieldsCount' => ServiceFieldDefinition::query()->count(),
            'canManageCategories' => PermissionHelper::adminCan($admin, 'services.categories.manage'),
            'canManageFields' => PermissionHelper::adminCan($admin, 'services.fields.manage'),
        ])->layout('layouts.dashboard');
    }
}
