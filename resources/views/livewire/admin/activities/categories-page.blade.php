<div class="space-y-6">
    {{-- Category list --}}
    <div class="border border-border bg-surface">
        <div class="flex items-center justify-between border-b border-border px-6 py-4">
            <h2 class="text-base font-medium text-text">{{ __('activities.categories') }}</h2>
            @if (! $showForm)
                <button wire:click="openCreate" class="bg-brand-primary px-4 py-1.5 text-sm text-white">
                    {{ __('activities.add_category') }}
                </button>
            @endif
        </div>

        {{-- MOBILE (md:hidden): house style --}}
        <div class="md:hidden p-3">
            @if ($categories->isNotEmpty())
                <x-admin.mobile.list>
                    @foreach ($categories as $cat)
                        <x-admin.mobile.list-row
                            :title="$cat->name_en"
                            :subtitle="trim(($cat->name_ne ?? '').' · #'.$cat->sort_order, ' ·') ?: null"
                            :status="$cat->is_active ? 'success' : 'muted'"
                            :status-label="$cat->is_active ? __('activities.yes') : __('activities.no')"
                            :chevron="false">
                            <button type="button" wire:click="openEdit({{ $cat->id }})" class="shrink-0 text-xs font-semibold text-brand-primary">
                                {{ __('activities.edit') }}
                            </button>
                        </x-admin.mobile.list-row>
                    @endforeach
                </x-admin.mobile.list>
            @else
                <x-admin.mobile.list>
                    <div class="am-empty">
                        <i aria-hidden="true" class="ph ph-folders text-3xl"></i>
                        <p class="text-sm">{{ __('activities.no_categories') }}</p>
                    </div>
                </x-admin.mobile.list>
            @endif
        </div>

        <table class="hidden md:table w-full text-sm text-text">
            <thead class="border-b border-border bg-surface/60">
                <tr class="text-left text-xs uppercase tracking-wide text-text-muted">
                    <th class="w-12 px-4 py-2.5 font-semibold">{{ __('activities.sort_order') }}</th>
                    <th class="px-3 py-2.5 font-semibold">{{ __('activities.category_name_en') }}</th>
                    <th class="px-3 py-2.5 font-semibold">{{ __('activities.category_name_ne') }}</th>
                    <th class="px-3 py-2.5 font-semibold">{{ __('activities.active') }}</th>
                    <th class="px-3 py-2.5 text-right font-semibold">{{ __('activities.col_actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($categories as $cat)
                    <tr class="border-b border-border last:border-0 hover:bg-surface/50">
                        <td class="px-4 py-2.5 text-text-muted tabular-nums">{{ $cat->sort_order }}</td>
                        <td class="px-3 py-2.5 font-medium text-text">{{ $cat->name_en }}</td>
                        <td class="px-3 py-2.5 text-text-muted">{{ $cat->name_ne ?? '—' }}</td>
                        <td class="px-3 py-2.5">
                            @if ($cat->is_active)
                                <span class="inline-flex items-center gap-1 border border-status-success/30 bg-status-success/10 px-2 py-0.5 text-xs font-medium text-status-success">
                                    <span class="h-1.5 w-1.5 rounded-full bg-status-success"></span>{{ __('activities.active') }}
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 border border-border bg-surface px-2 py-0.5 text-xs font-medium text-text-muted">
                                    <span class="h-1.5 w-1.5 rounded-full bg-text-muted"></span>{{ __('activities.inactive') }}
                                </span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex items-center justify-end gap-3">
                                <button wire:click="moveUp({{ $cat->id }})" class="text-text-muted hover:text-text" title="{{ __('activities.move_up') }}">&#8593;</button>
                                <button wire:click="moveDown({{ $cat->id }})" class="text-text-muted hover:text-text" title="{{ __('activities.move_down') }}">&#8595;</button>
                                <button wire:click="openEdit({{ $cat->id }})" class="text-xs text-text-muted hover:text-text">{{ __('activities.edit') }}</button>
                                <button wire:click="confirmDelete({{ $cat->id }})" class="text-xs text-status-danger hover:underline">{{ __('activities.delete') }}</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-4 text-center text-text-muted">{{ __('activities.no_categories') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Create / Edit form --}}
    @if ($showForm)
        <div class="border border-border bg-surface p-6 space-y-4">
            <h3 class="text-sm font-medium text-text">
                {{ $editingId ? __('activities.edit_category') : __('activities.add_category') }}
            </h3>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('activities.category_name_en') }} <span class="text-status-danger">*</span></label>
                    <input wire:model="name_en" type="text" class="w-full border border-border bg-surface p-2 text-sm text-text">
                    @error('name_en') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('activities.category_name_ne') }}</label>
                    <input wire:model="name_ne" type="text" class="w-full border border-border bg-surface p-2 text-sm text-text">
                    @error('name_ne') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @if ($koActive)
                    <div>
                        <label class="mb-1 block text-xs text-text-muted">{{ __('activities.category_name_ko') }}</label>
                        <input wire:model="name_ko" type="text" class="w-full border border-border bg-surface p-2 text-sm text-text">
                        @error('name_ko') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('activities.sort_order') }}</label>
                    <input wire:model="sort_order" type="number" min="0" class="w-full border border-border bg-surface p-2 text-sm text-text">
                    @error('sort_order') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="flex items-center gap-2 pt-5">
                    <input type="checkbox" wire:model="is_active" id="cat-active" class="border-border">
                    <label for="cat-active" class="text-sm text-text">{{ __('activities.active') }}</label>
                </div>
            </div>

            <div class="flex gap-3 pt-2">
                <button wire:click="save" class="bg-brand-primary px-5 py-2 text-sm text-white">{{ __('activities.save') }}</button>
                <button wire:click="cancel" class="border border-border px-5 py-2 text-sm text-text">{{ __('activities.cancel') }}</button>
            </div>
        </div>
    @endif

    {{-- Delete confirmation modal --}}
    @if ($confirmDeleteId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div class="border border-border bg-surface p-6 shadow-lg" style="min-width: 320px; max-width: 480px;">
                <p class="text-sm text-text">{{ __('activities.confirm_delete_category') }}</p>
                <div class="mt-4 flex gap-3">
                    <button wire:click="delete" class="bg-status-danger px-5 py-2 text-sm text-white">{{ __('activities.delete') }}</button>
                    <button wire:click="$set('confirmDeleteId', null)" class="border border-border px-5 py-2 text-sm text-text">{{ __('activities.cancel') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
