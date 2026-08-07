<div class="space-y-4">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-semibold text-text">{{ __('price_list.price_list') }}</h1>
        @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage'))
            <div class="flex items-center gap-3">
                @if (! empty($editing))
                    <button wire:click="saveBulk" class="bg-brand-primary px-4 py-1.5 text-sm text-white">
                        {{ __('price_list.save_all') }}
                    </button>
                @endif
                <button wire:click="addItem" class="border border-border px-4 py-1.5 text-sm text-text">
                    {{ __('price_list.add_item') }}
                </button>
            </div>
        @endif
    </div>

    {{-- Filters --}}
    <div class="flex flex-wrap items-center gap-3">
        <x-admin.select wire:model.live="categoryFilter" class="border border-border bg-surface px-3 py-1 text-sm text-text">
            <option value="">{{ __('price_list.filter_all_categories') }}</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
            @endforeach
        </x-admin.select>
        <input wire:model.live.debounce.300ms="search"
               type="search"
               placeholder="{{ __('price_list.search_placeholder') }}"
               class="border border-border bg-surface px-3 py-1 text-sm text-text w-56">
    </div>

    {{-- Grid table --}}
    <div class="border border-border bg-surface overflow-x-auto">
        <table class="w-full text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-3 py-2">{{ __('price_list.col_image') }}</th>
                    <th class="px-4 py-2">{{ __('price_list.col_name') }}</th>
                    <th class="px-3 py-2">{{ __('price_list.col_brand') }}</th>
                    <th class="px-3 py-2">{{ __('price_list.col_pack_size') }}</th>
                    <th class="px-3 py-2 text-right">{{ __('price_list.tier_stockist') }}</th>
                    <th class="px-3 py-2 text-right">{{ __('price_list.tier_distributor') }}</th>
                    <th class="px-3 py-2 text-right">{{ __('price_list.tier_wholesale') }}</th>
                    <th class="px-3 py-2 text-right">{{ __('price_list.tier_retail') }}</th>
                    <th class="px-3 py-2 text-right">{{ __('price_list.tier_mrp') }}</th>
                    <th class="px-3 py-2">{{ __('price_list.active') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    @php $isEditing = isset($editing[$item->id]); @endphp
                    <tr class="border-b border-border {{ $isEditing ? 'bg-surface' : '' }}">
                        {{-- Product image --}}
                        <td class="px-3 py-2">
                            @php $canManage = \App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage'); @endphp
                            <div class="flex flex-col items-start gap-1">
                                @if ($item->image)
                                    <img src="{{ $item->image->url() }}" alt="{{ $item->name_en }}"
                                         class="h-12 w-12 border border-border object-cover">
                                @else
                                    <div class="flex h-12 w-12 items-center justify-center border border-dashed border-border text-xs text-text-muted">—</div>
                                @endif

                                @if ($canManage)
                                    <label class="cursor-pointer text-xs text-text-muted hover:text-text">
                                        <span>{{ $item->image ? __('price_list.change_image') : __('price_list.upload_image') }}</span>
                                        <input type="file" class="hidden" accept="image/*"
                                               wire:model="imageUploads.{{ $item->id }}"
                                               wire:change="uploadImage({{ $item->id }})">
                                    </label>
                                    @error('imageUploads.' . $item->id)
                                        <p class="text-xs text-status-danger">{{ $message }}</p>
                                    @enderror
                                    @if ($item->image)
                                        <button wire:click="removeImage({{ $item->id }})"
                                                wire:confirm="{{ __('price_list.confirm_remove_image') }}"
                                                class="text-xs text-status-danger">{{ __('price_list.remove_image') }}</button>
                                    @endif
                                    <div wire:loading wire:target="imageUploads.{{ $item->id }}" class="text-xs text-text-muted">…</div>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-2">
                            <div class="font-medium">{{ $item->name_en }}</div>
                            @if ($item->name_ne)
                                <div class="text-xs text-text-muted">{{ $item->name_ne }}</div>
                            @endif
                            @if ($item->category)
                                <div class="text-xs text-text-muted">{{ $item->category->name_en }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-text-muted">{{ $item->brand ?? '—' }}</td>
                        <td class="px-3 py-2 text-text-muted">{{ $item->pack_size ?? '—' }}</td>

                        {{-- Stockist --}}
                        <td class="px-3 py-2 text-right">
                            @if ($isEditing)
                                <input type="number" step="0.01" min="0" max="9999999999.99"
                                       wire:model="editing.{{ $item->id }}.price_stockist"
                                       class="w-28 border border-border bg-surface p-1 text-right text-sm text-text">
                                @error('editing.' . $item->id . '.price_stockist')
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror
                            @else
                                {{ $item->price_stockist !== null ? number_format((float)$item->price_stockist, 2) : '—' }}
                            @endif
                        </td>

                        {{-- Distributor --}}
                        <td class="px-3 py-2 text-right">
                            @if ($isEditing)
                                <input type="number" step="0.01" min="0" max="9999999999.99"
                                       wire:model="editing.{{ $item->id }}.price_distributor"
                                       class="w-28 border border-border bg-surface p-1 text-right text-sm text-text">
                                @error('editing.' . $item->id . '.price_distributor')
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror
                            @else
                                {{ $item->price_distributor !== null ? number_format((float)$item->price_distributor, 2) : '—' }}
                            @endif
                        </td>

                        {{-- Wholesale --}}
                        <td class="px-3 py-2 text-right">
                            @if ($isEditing)
                                <input type="number" step="0.01" min="0" max="9999999999.99"
                                       wire:model="editing.{{ $item->id }}.price_wholesale"
                                       class="w-28 border border-border bg-surface p-1 text-right text-sm text-text">
                                @error('editing.' . $item->id . '.price_wholesale')
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror
                            @else
                                {{ $item->price_wholesale !== null ? number_format((float)$item->price_wholesale, 2) : '—' }}
                            @endif
                        </td>

                        {{-- Retail --}}
                        <td class="px-3 py-2 text-right">
                            @if ($isEditing)
                                <input type="number" step="0.01" min="0" max="9999999999.99"
                                       wire:model="editing.{{ $item->id }}.price_retail"
                                       class="w-28 border border-border bg-surface p-1 text-right text-sm text-text">
                                @error('editing.' . $item->id . '.price_retail')
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror
                            @else
                                {{ $item->price_retail !== null ? number_format((float)$item->price_retail, 2) : '—' }}
                            @endif
                        </td>

                        {{-- MRP --}}
                        <td class="px-3 py-2 text-right">
                            @if ($isEditing)
                                <input type="number" step="0.01" min="0" max="9999999999.99"
                                       wire:model="editing.{{ $item->id }}.price_mrp"
                                       class="w-28 border border-border bg-surface p-1 text-right text-sm text-text">
                                @error('editing.' . $item->id . '.price_mrp')
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror
                            @else
                                {{ $item->price_mrp !== null ? number_format((float)$item->price_mrp, 2) : '—' }}
                            @endif
                        </td>

                        <td class="px-3 py-2">
                            @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage'))
                                <button wire:click="toggleActive({{ $item->id }})"
                                        class="text-xs {{ $item->is_active ? 'text-text' : 'text-text-muted' }}">
                                    {{ $item->is_active ? __('price_list.yes') : __('price_list.no') }}
                                </button>
                            @else
                                <span class="{{ $item->is_active ? 'text-text' : 'text-text-muted' }}">
                                    {{ $item->is_active ? __('price_list.yes') : __('price_list.no') }}
                                </span>
                            @endif
                        </td>

                        <td class="px-3 py-2">
                            <div class="flex items-center gap-2">
                                @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage'))
                                    @if ($isEditing)
                                        <button wire:click="saveRow({{ $item->id }})"
                                                class="text-xs text-text-muted hover:text-text">{{ __('price_list.save') }}</button>
                                        <button wire:click="cancelEditing({{ $item->id }})"
                                                class="text-xs text-text-muted hover:text-text">{{ __('price_list.cancel') }}</button>
                                    @else
                                        <button wire:click="moveUp({{ $item->id }})" class="text-text-muted hover:text-text" title="{{ __('price_list.move_up') }}">&#8593;</button>
                                        <button wire:click="moveDown({{ $item->id }})" class="text-text-muted hover:text-text" title="{{ __('price_list.move_down') }}">&#8595;</button>
                                        <button wire:click="startEditing({{ $item->id }})"
                                                class="text-xs text-text-muted hover:text-text">{{ __('price_list.edit') }}</button>
                                        <button wire:click="deleteItem({{ $item->id }})"
                                                wire:confirm="{{ __('price_list.confirm_delete_item') }}"
                                                class="text-xs text-status-danger">{{ __('price_list.delete') }}</button>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="px-6 py-8 text-center text-text-muted">
                            {{ __('price_list.no_items') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if ($items->hasPages())
            <div class="border-t border-border px-6 py-3">
                {{ $items->links() }}
            </div>
        @endif
    </div>
</div>
