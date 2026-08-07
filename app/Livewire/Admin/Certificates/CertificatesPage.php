<?php

namespace App\Livewire\Admin\Certificates;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class CertificatesPage extends Component
{
    #[Url(except: 'design')]
    public string $tab = 'design';

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();

        abort_unless(
            PermissionHelper::adminCan($admin, 'certificates.design')
            || PermissionHelper::adminCan($admin, 'certificates.generate'),
            403
        );

        if ($tab && in_array($tab, ['design', 'generate'], true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['design', 'generate'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.certificates.certificates-page')
            ->layout('layouts.dashboard', [
                'title' => __('nav.admin.certificates'),
            ]);
    }
}
