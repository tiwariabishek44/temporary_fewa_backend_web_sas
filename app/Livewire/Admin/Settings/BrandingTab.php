<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

class BrandingTab extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    #[Validate('required|image|max:1024')] // 1 MB
    public $logo;

    public function saveLogo(): void
    {
        $this->validate();
        $bytes = file_get_contents($this->logo->getRealPath());
        Storage::disk('public')->putTracked(TenantPaths::brandingLogo(), $bytes);
        $this->logo = null;
        $this->toastSuccess(__('settings.branding.logo_saved'));
    }

    public function render()
    {
        return view('livewire.admin.settings.branding-tab');
    }
}
