<?php

namespace App\Livewire\Admin\ProductListings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Services\ProductListings\ProductListingSettings;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Settings extends Component
{
    use InteractsWithToasts;

    public bool $autoApprove = false;

    public bool $publicEnabled = true;

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.settings.manage')) {
            abort(403);
        }
        $this->autoApprove = ProductListingSettings::isAutoApprove();
        $this->publicEnabled = ProductListingSettings::isPublicEnabled();
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.settings.manage')) {
            abort(403);
        }
        ProductListingSettings::setAutoApprove($this->autoApprove);
        ProductListingSettings::setPublicEnabled($this->publicEnabled);
        $this->toastSuccess(__('Settings saved.'));
    }

    public function render(): View
    {
        return view('livewire.admin.product-listings.settings')->layout('layouts.dashboard');
    }
}
