<?php

namespace App\Livewire\Admin\Remittance;

use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Remittance admin landing — a 3-card hub behind the single "Remittance"
 * sidebar item. Card 1 → the provider entries list (remittance.manage),
 * Card 2 → Page Content singleton (remittance.manage), Card 3 → Custom Fields
 * (remittance.fields.manage). Each card shows a live count and is only linkable
 * when the admin holds that area's permission.
 */
class RemittanceHub extends Component
{
    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.view')) {
            abort(403);
        }
    }

    public function render(): View
    {
        $admin = auth('admin')->user();

        return view('livewire.admin.remittance.remittance-hub', [
            'entriesCount' => RemittanceEntry::query()->count(),
            'fieldsCount' => RemittanceFieldDefinition::query()->count(),
            'canManageEntries' => PermissionHelper::adminCan($admin, 'remittance.manage'),
            'canManageFields' => PermissionHelper::adminCan($admin, 'remittance.fields.manage'),
        ])->layout('layouts.dashboard');
    }
}
