<div>
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('loans.settings.frequencies.page_title')"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" class="mb-4" />

    @unless ($showForm)
        <x-admin.mobile.fab wire:click="newFrequency" icon="plus" :label="__('loans.settings.frequencies.add_button')" class="md:hidden" />
    @endunless

    <div class="md:border md:border-border md:bg-white p-0 md:p-6 md:shadow-sm">
        <div class="hidden md:flex items-center justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold text-text">{{ __('loans.settings.frequencies.page_title') }}</h1>
                <p class="mt-1 text-sm text-text-muted">{{ __('loans.settings.frequencies.page_subtitle') }}</p>
            </div>
            @unless ($showForm)
                <button type="button" wire:click="newFrequency"
                    class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90">
                    <i class="ph ph-plus"></i> {{ __('loans.settings.frequencies.add_button') }}
                </button>
            @endunless
        </div>

        @if ($showForm)
            <div class="mt-6 border border-border bg-surface p-5">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                    {{ $editingId ? __('loans.settings.frequencies.edit_title') : __('loans.settings.frequencies.create_title') }}
                </h2>
                <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.frequencies.name') }}</label>
                        <input type="text" wire:model.defer="name"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            placeholder="{{ __('loans.settings.frequencies.name_placeholder') }}">
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.frequencies.unit') }}</label>
                        <x-admin.select wire:model.defer="intervalUnit"
                            class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @foreach ($unitOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-admin.select>
                        @error('intervalUnit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.frequencies.count') }}</label>
                        <input type="number" min="1" wire:model.defer="intervalCount"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('intervalCount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.frequencies.sort_order') }}</label>
                        <input type="number" min="0" wire:model.defer="sortOrder"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    </div>
                </div>
                <div class="mt-4 flex items-center gap-3">
                    <label class="inline-flex items-center gap-2 text-sm text-text">
                        <input type="checkbox" wire:model.defer="isActive" class="border-border">
                        <span>{{ __('loans.settings.frequencies.is_active') }}</span>
                    </label>
                </div>
                <div class="mt-5 flex items-center gap-2">
                    <button type="button" wire:click="save"
                        class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90">
                        <i class="ph ph-check"></i> {{ __('loans.settings.save') }}
                    </button>
                    <button type="button" wire:click="cancel"
                        class="inline-flex items-center gap-2 border border-border bg-white px-4 py-2 text-sm font-semibold text-text-muted hover:bg-surface">
                        {{ __('loans.settings.cancel') }}
                    </button>
                </div>
            </div>
        @endif

        <div class="mt-6 overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead>
                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                        <th class="px-4 py-3">{{ __('loans.settings.frequencies.table.name') }}</th>
                        <th class="px-4 py-3">{{ __('loans.settings.frequencies.table.interval') }}</th>
                        <th class="px-4 py-3">{{ __('loans.settings.frequencies.table.status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.settings.frequencies.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($frequencies as $freq)
                        <tr class="text-sm text-text">
                            <td class="px-4 py-3 font-medium">{{ $freq->name }}</td>
                            <td class="px-4 py-3 text-text-muted">
                                {{ $freq->interval_count }} {{ $unitOptions[$freq->interval_unit] ?? $freq->interval_unit }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($freq->is_active)
                                    <span class="inline-flex bg-green-50 px-2 py-1 text-xs font-semibold text-green-700">{{ __('loans.settings.frequencies.status_active') }}</span>
                                @else
                                    <span class="inline-flex bg-surface px-2 py-1 text-xs font-semibold text-text-muted">{{ __('loans.settings.frequencies.status_inactive') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-2">
                                    <button type="button" wire:click="edit({{ $freq->id }})" class="text-xs text-brand-primary hover:underline">{{ __('loans.settings.edit') }}</button>
                                    <button type="button" wire:click="toggleActive({{ $freq->id }})" class="text-xs text-text-muted hover:underline">
                                        {{ $freq->is_active ? __('loans.settings.deactivate') : __('loans.settings.activate') }}
                                    </button>
                                    <button type="button" wire:click="delete({{ $freq->id }})"
                                        wire:confirm="{{ __('loans.settings.frequencies.delete_confirm') }}"
                                        class="text-xs text-red-600 hover:underline">{{ __('loans.settings.delete') }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-text-muted">{{ __('loans.settings.frequencies.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
