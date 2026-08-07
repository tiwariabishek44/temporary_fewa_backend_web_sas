<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\BlockedIp;
use App\Services\Auth\LoginSecurityService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class BlockedIpTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public string $guard = '';

    protected $paginationTheme = 'tailwind';

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'guard'])) {
            $this->resetPage();
        }
    }

    public function unblock(int $id): void
    {
        $block = BlockedIp::query()->findOrFail($id);

        /** @var \App\Models\AdminUser $admin */
        $admin = auth('admin')->user();

        app(LoginSecurityService::class)->unblock($block, $admin);

        $this->toastSuccess(__('IP address has been unblocked.'));
    }

    public function render(): View
    {
        $blocks = BlockedIp::query()
            ->when($this->search !== '', function ($query): void {
                $query->where('ip_address', 'like', '%'.$this->search.'%');
            })
            ->when($this->status === 'active', function ($query): void {
                $query->active();
            })
            ->when($this->status === 'expired', function ($query): void {
                $query->whereNull('unblocked_at')
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', now());
            })
            ->when($this->status === 'unblocked', function ($query): void {
                $query->whereNotNull('unblocked_at');
            })
            ->when($this->guard !== '', function ($query): void {
                $query->where('guard', $this->guard);
            })
            ->latest('blocked_at')
            ->paginate(15);

        return view('livewire.admin.settings.blocked-ip-table', [
            'blocks' => $blocks,
        ])->layout('layouts.dashboard', [
            'title' => __('Security — Blocked IPs'),
        ]);
    }
}
