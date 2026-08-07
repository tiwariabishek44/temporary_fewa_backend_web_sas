<div class="space-y-6">
    {{-- Category list --}}
    <div class="border border-border bg-surface">
        <div class="flex items-center justify-between border-b border-border px-6 py-4">
            <h2 class="text-base font-medium text-text">{{ __('price_list.categories') }}</h2>
            @if (! $showForm)
                <button wire:click="openCreate" class="bg-brand-primary px-4 py-1.5 text-sm text-white">
                    {{ __('price_list.add_category') }}
                </button>
            @endif
        </div>

        <table class="w-full text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-6 py-2">{{ __('price_list.category_name_en') }}</th>
                    <th class="px-3 py-2">{{ __('price_list.category_name_ne') }}</th>
                    <th class="px-3 py-2">{{ __('price_list.sort_order') }}</th>
                    <th class="px-3 py-2">{{ __('price_list.active') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($categories as $cat)
                    <tr class="border-b border-border">
                        <td class="px-6 py-2">{{ $cat->name_en }}</td>
                        <td class="px-3 py-2 text-text-muted">{{ $cat->name_ne ?? '—' }}</td>
                        <td class="px-3 py-2 text-text-muted">{{ $cat->sort_order }}</td>
                        <td class="px-3 py-2">{{ $cat->is_active ? __('price_list.yes') : __('price_list.no') }}</td>
                        <td class="px-3 py-2">
                            <div class="flex items-center gap-3">
                                <button wire:click="moveUp({{ $cat->id }})" class="text-text-muted hover:text-text" title="{{ __('price_list.move_up') }}">&#8593;</button>
                                <button wire:click="moveDown({{ $cat->id }})" class="text-text-muted hover:text-text" title="{{ __('price_list.move_down') }}">&#8595;</button>
                                <button wire:click="openEdit({{ $cat->id }})" class="text-xs text-text-muted hover:text-text">{{ __('price_list.edit') }}</button>
                                <button wire:click="confirmDelete({{ $cat->id }})" class="text-xs text-status-danger">{{ __('price_list.delete') }}</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-4 text-center text-text-muted">{{ __('price_list.no_categories') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Create / Edit form --}}
    @if ($showForm)
        <div class="border border-border bg-surface p-6 space-y-4">
            <h3 class="text-sm font-medium text-text">
                {{ $editingId ? __('price_list.edit_category') : __('price_list.add_category') }}
            </h3>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('price_list.category_name_en') }} <span class="text-status-danger">*</span></label>
                    <input wire:model="name_en" type="text" class="w-full border border-border bg-surface p-2 text-sm text-text">
                    @error('name_en') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('price_list.category_name_ne') }}</label>
                    <input wire:model="name_ne" type="text" class="w-full border border-border bg-surface p-2 text-sm text-text">
                    @error('name_ne') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @if ($koActive)
                    <div>
                        <label class="mb-1 block text-xs text-text-muted">{{ __('price_list.category_name_ko') }}</label>
                        <input wire:model="name_ko" type="text" class="w-full border border-border bg-surface p-2 text-sm text-text">
                        @error('name_ko') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('price_list.sort_order') }}</label>
                    <input wire:model="sort_order" type="number" min="0" class="w-full border border-border bg-surface p-2 text-sm text-text">
                    @error('sort_order') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="flex items-center gap-2 pt-5">
                    <input type="checkbox" wire:model="is_active" id="cat-active" class="border-border">
                    <label for="cat-active" class="text-sm text-text">{{ __('price_list.active') }}</label>
                </div>
            </div>

            <div class="flex gap-3 pt-2">
                <button wire:click="save" class="bg-brand-primary px-5 py-2 text-sm text-white">{{ __('price_list.save') }}</button>
                <button wire:click="cancel" class="border border-border px-5 py-2 text-sm text-text">{{ __('price_list.cancel') }}</button>
            </div>
        </div>
    @endif

    {{-- Delete confirmation modal --}}
    @if ($confirmDeleteId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div class="border border-border bg-surface p-6 shadow-lg" style="min-width: 320px; max-width: 480px;">
                <p class="text-sm text-text">{{ __('price_list.confirm_delete_category') }}</p>
                <div class="mt-4 flex gap-3">
                    <button wire:click="delete" class="bg-status-danger px-5 py-2 text-sm text-white">{{ __('price_list.delete') }}</button>
                    <button wire:click="$set('confirmDeleteId', null)" class="border border-border px-5 py-2 text-sm text-text">{{ __('price_list.cancel') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
