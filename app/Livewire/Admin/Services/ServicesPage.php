<?php

namespace App\Livewire\Admin\Services;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Service;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class ServicesPage extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.view')) {
            abort(403);
        }
    }

    public function delete(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.manage')) {
            abort(403);
        }

        $service = Service::findOrFail($id);
        $service->delete();

        $this->toastSuccess(__('services.service_deleted'));
    }

    public function render(): View
    {
        $services = Service::query()
            ->with('category')
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.admin.services.services-page', [
            'services' => $services,
        ])->layout('layouts.dashboard');
    }
}
