<?php

namespace App\Livewire\Admin\Recall;

use App\Models\RecallNotice;
use App\Services\Recalls\RecallPublishService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Component;

class Detail extends Component
{
    public RecallNotice $recall;
    public string $activeTab = 'overview';
    public string $withdrawReason = '';

    public function mount(RecallNotice $recall): void
    {
        $admin = auth('admin')->user();
        abort_unless(
            PermissionHelper::adminCan($admin, 'recall.notices.view') ||
            PermissionHelper::adminCan($admin, 'recall.notices.manage'),
            403
        );
        $this->recall = $recall->load('items');
    }

    public function withdraw(RecallPublishService $service): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'recall.notices.manage'),
            403
        );
        $service->withdraw($this->recall, $this->withdrawReason ?: null);
        $this->recall->refresh();
        $this->dispatch('saved', 'Recall withdrawn.');
    }

    public function render()
    {
        $aggregates = collect();
        if ($this->activeTab === 'reports') {
            $aggregates = $this->recall->items->map(function ($item) {
                $reports = $this->recall->reports()->where('recall_item_id', $item->id);
                return (object) [
                    'item'         => $item,
                    'count'        => $reports->count(),
                    'sum_stock_in' => (int) $reports->sum('stock_in_qty'),
                    'sum_sold'     => (int) $reports->sum('sold_qty'),
                    'sum_returned' => (int) $reports->sum('returned_qty'),
                ];
            });
        }

        return view('livewire.admin.recall.detail', compact('aggregates'))
            ->layout('layouts.dashboard', ['title' => __('recall.title_detail')]);
    }
}
