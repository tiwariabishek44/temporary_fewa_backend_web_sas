<?php

namespace App\Livewire\Superadmin\System\Apis;

use App\Models\ApiEndpoint;
use App\Models\SuperadminApiEndpointPin;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Component;

class EndpointTree extends Component
{
    public const PINNED_GROUP = '★ Pinned';

    public ?int $selectedId = null;

    public string $search = '';

    /** @var array<string,bool> */
    public array $expanded = [];

    public function mount(?int $selectedId = null): void
    {
        $this->selectedId = $selectedId;
    }

    public function updatingSearch(): void
    {
        // No-op; reactive search via wire:model.live.debounce.
    }

    public function select(int $id): void
    {
        $this->selectedId = $id;
        $this->dispatch('endpoint-selected', id: $id);
    }

    public function toggleGroup(string $tag): void
    {
        $this->expanded[$tag] = ! ($this->expanded[$tag] ?? true);
    }

    public function togglePin(int $endpointId): void
    {
        $userId = auth('superadmin')->id();
        if (! $userId) {
            return;
        }

        $existing = SuperadminApiEndpointPin::query()
            ->where('superadmin_user_id', $userId)
            ->where('api_endpoint_id', $endpointId)
            ->first();

        if ($existing) {
            $existing->delete();
            $this->dispatch('toast', type: 'success', message: 'Unpinned.');
            return;
        }

        SuperadminApiEndpointPin::create([
            'superadmin_user_id' => $userId,
            'api_endpoint_id' => $endpointId,
        ]);
        $this->dispatch('toast', type: 'success', message: 'Pinned.');
    }

    public function syncNow(): void
    {
        Artisan::call('apis:sync');

        $this->dispatch('toast', type: 'success', message: 'Endpoints synced.');
    }

    public function render(): View
    {
        $userId = auth('superadmin')->id();

        $pinnedIds = $userId
            ? SuperadminApiEndpointPin::query()
                ->where('superadmin_user_id', $userId)
                ->orderByDesc('created_at')
                ->pluck('api_endpoint_id')
                ->all()
            : [];

        $endpoints = ApiEndpoint::query()
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('uri', 'like', '%'.$this->search.'%')
                        ->orWhere('tag', 'like', '%'.$this->search.'%')
                        ->orWhere('route_name', 'like', '%'.$this->search.'%');
                });
            })
            ->orderBy('tag')
            ->orderBy('uri')
            ->get();

        $pinnedSet = array_flip($pinnedIds);
        $pinned = $endpoints
            ->filter(fn (ApiEndpoint $e): bool => isset($pinnedSet[$e->id]))
            ->sortBy(fn (ApiEndpoint $e) => array_search($e->id, $pinnedIds, true))
            ->values();

        $rest = $endpoints
            ->reject(fn (ApiEndpoint $e): bool => isset($pinnedSet[$e->id]))
            ->groupBy(fn (ApiEndpoint $e): string => $e->tag ?: 'Untagged');

        $groupedEndpoints = collect();
        if ($pinned->isNotEmpty()) {
            $groupedEndpoints->put(self::PINNED_GROUP, $pinned);
        }
        foreach ($rest as $tag => $items) {
            $groupedEndpoints->put($tag, $items);
        }

        return view('livewire.superadmin.system.apis.endpoint-tree', [
            'groupedEndpoints' => $groupedEndpoints,
            'pinnedSet' => $pinnedSet,
            'pinnedGroupKey' => self::PINNED_GROUP,
        ]);
    }
}
