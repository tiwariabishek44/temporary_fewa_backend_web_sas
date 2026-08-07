<div>
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('loans.settings.rules.page_title')"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" class="mb-4" />

    @unless ($showForm)
        <x-admin.mobile.fab wire:click="newRule" icon="plus" :label="__('loans.settings.rules.add_button')" class="md:hidden" />
    @endunless

    <div class="md:border md:border-border md:bg-white p-0 md:p-6 md:shadow-sm">
        <div class="hidden md:flex items-center justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold text-text">{{ __('loans.settings.rules.page_title') }}</h1>
                <p class="mt-1 text-sm text-text-muted">{{ __('loans.settings.rules.page_subtitle') }}</p>
            </div>
            @unless ($showForm)
                <button type="button" wire:click="newRule"
                    class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90">
                    <i class="ph ph-plus"></i> {{ __('loans.settings.rules.add_button') }}
                </button>
            @endunless
        </div>

        @if ($showForm)
            <div class="mt-6 border border-border bg-surface p-5">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                    {{ $editingId ? __('loans.settings.rules.edit_title') : __('loans.settings.rules.create_title') }}
                </h2>
                <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.rules.stage_key') }}</label>
                        <input type="text" wire:model.defer="stageKey"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm font-mono focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            placeholder="due_soon_5_days">
                        @error('stageKey') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.rules.label_en') }}</label>
                        <input type="text" wire:model.defer="labelEn"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('labelEn') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.rules.label_ne') }}</label>
                        <input type="text" wire:model.defer="labelNe"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    </div>
                    @if ($koActive)
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.rules.label_ko') }}</label>
                        <input type="text" wire:model.defer="labelKo"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('labelKo') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    @endif
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.rules.offset_days') }}</label>
                        <input type="number" wire:model.defer="offsetDays"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <p class="mt-1 text-xs text-text-muted">{{ __('loans.settings.rules.offset_help') }}</p>
                        @error('offsetDays') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.rules.recurring_every_days') }}</label>
                        <input type="number" min="1" wire:model.defer="recurringEveryDays"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            placeholder="{{ __('loans.settings.rules.recurring_placeholder') }}">
                        <p class="mt-1 text-xs text-text-muted">{{ __('loans.settings.rules.recurring_help') }}</p>
                        @error('recurringEveryDays') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.rules.sort_order') }}</label>
                        <input type="number" min="0" wire:model.defer="sortOrder"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    </div>
                </div>
                <div class="mt-4 flex items-center gap-3">
                    <label class="inline-flex items-center gap-2 text-sm text-text">
                        <input type="checkbox" wire:model.defer="isActive" class="border-border">
                        <span>{{ __('loans.settings.rules.is_active') }}</span>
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
                        <th class="px-4 py-3">{{ __('loans.settings.rules.table.stage') }}</th>
                        <th class="px-4 py-3">{{ __('loans.settings.rules.table.when') }}</th>
                        <th class="px-4 py-3">{{ __('loans.settings.rules.table.recurring') }}</th>
                        <th class="px-4 py-3">{{ __('loans.settings.rules.table.status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.settings.rules.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($rules as $rule)
                        <tr class="text-sm text-text">
                            <td class="px-4 py-3">
                                <div class="font-medium">{{ $rule->label_en }}</div>
                                <div class="text-xs font-mono text-text-muted">{{ $rule->stage_key }}</div>
                            </td>
                            <td class="px-4 py-3 text-text-muted">
                                @if ($rule->offset_days < 0)
                                    {{ __('loans.settings.rules.when_before', ['n' => abs($rule->offset_days)]) }}
                                @elseif ($rule->offset_days === 0)
                                    {{ __('loans.settings.rules.when_on') }}
                                @else
                                    {{ __('loans.settings.rules.when_after', ['n' => $rule->offset_days]) }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-text-muted">
                                @if ($rule->recurring_every_days)
                                    {{ __('loans.settings.rules.recurring_value', ['n' => $rule->recurring_every_days]) }}
                                @else
                                    <span class="text-xs">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($rule->is_active)
                                    <span class="inline-flex bg-green-50 px-2 py-1 text-xs font-semibold text-green-700">{{ __('loans.settings.frequencies.status_active') }}</span>
                                @else
                                    <span class="inline-flex bg-surface px-2 py-1 text-xs font-semibold text-text-muted">{{ __('loans.settings.frequencies.status_inactive') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-2">
                                    <button type="button" wire:click="edit({{ $rule->id }})" class="text-xs text-brand-primary hover:underline">{{ __('loans.settings.edit') }}</button>
                                    <button type="button" wire:click="toggleActive({{ $rule->id }})" class="text-xs text-text-muted hover:underline">
                                        {{ $rule->is_active ? __('loans.settings.deactivate') : __('loans.settings.activate') }}
                                    </button>
                                    <button type="button" wire:click="delete({{ $rule->id }})"
                                        wire:confirm="{{ __('loans.settings.rules.delete_confirm') }}"
                                        class="text-xs text-red-600 hover:underline">{{ __('loans.settings.delete') }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-text-muted">{{ __('loans.settings.rules.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
