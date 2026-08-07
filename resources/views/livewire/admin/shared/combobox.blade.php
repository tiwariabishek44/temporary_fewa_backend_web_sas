{{-- Backing view for <x-admin.combobox>. No Alpine: everything is server-driven
     Livewire, so the component also works anywhere Alpine is absent. --}}
<div data-combobox="{{ $name }}" data-combobox-source="{{ $source }}">
    @if ($value !== null && $selectedLabel !== null)
        {{-- Selected chip --}}
        <div class="flex items-center justify-between border border-border bg-surface-alt px-3 py-2 text-sm text-text">
            <span data-combobox-selected>{{ $selectedLabel }}</span>
            @unless ($disabled)
                <button type="button" wire:click="clear"
                    data-combobox-clear
                    class="text-xs font-semibold text-brand-primary hover:underline">{{ __('Change') }}</button>
            @endunless
        </div>
    @elseif (! $showCreate)
        <input wire:model.live.debounce.300ms="search" type="text"
            @disabled($disabled)
            placeholder="{{ $placeholder !== '' ? $placeholder : __('Type to search…') }}"
            data-combobox-search
            class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:bg-surface-alt">

        @if ($search !== '' && ! $disabled)
            <div class="mt-1 max-h-44 overflow-y-auto border border-border bg-white">
                @forelse ($options as $option)
                    <button type="button" wire:click="select('{{ $option->getKey() }}')"
                        data-combobox-option="{{ $option->getKey() }}"
                        class="block w-full px-3 py-2 text-left text-sm text-text hover:bg-surface-alt">
                        {{ $option->{$labelColumn} }}
                    </button>
                @empty
                    <p class="px-3 py-2 text-sm text-text-muted">{{ __('No matches.') }}</p>
                @endforelse
            </div>
        @endif

        @if ($canCreate)
            <button type="button" wire:click="startCreate"
                data-combobox-create-toggle
                class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-brand-primary hover:underline">
                <x-icon name="plus" class="h-3.5 w-3.5" />
                {{ __('Create new') }}
            </button>
        @endif
    @endif

    @if ($showCreate)
        <div class="mt-1 space-y-2 border border-border bg-surface-alt p-3">
            <input wire:model="newLabel" type="text"
                wire:keydown.enter.prevent="create"
                data-combobox-new-label
                placeholder="{{ __('Name') }}"
                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            @error('newLabel')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
            <div class="flex gap-2">
                <button type="button" wire:click="create"
                    data-combobox-create
                    class="bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-primary/90">
                    {{ __('Create') }}
                </button>
                <button type="button" wire:click="cancelCreate"
                    class="border border-border bg-white px-3 py-1.5 text-xs font-medium text-text-muted transition hover:bg-surface-alt">
                    {{ __('Cancel') }}
                </button>
            </div>
        </div>
    @endif
</div>
