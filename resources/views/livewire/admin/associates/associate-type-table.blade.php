<div class="space-y-5">
    {{-- Header + add button --}}
    <div class="admin-toolbar flex items-center justify-between">
        <div>
            <h2 class="font-display text-lg font-semibold text-text">{{ __('associates.types.heading') }}</h2>
            <p class="text-sm text-text-muted">{{ __('associates.types.subheading') }}</p>
        </div>
        @unless ($showForm)
            <button type="button" wire:click="add"
                class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                {{ __('associates.actions.add_type') }}
            </button>
        @endunless
    </div>

    {{-- Inline add/edit form --}}
    @if ($showForm)
        <form wire:submit.prevent="save" class="border border-border bg-surface/40 p-5 space-y-4">
            <h3 class="text-sm font-semibold text-text">
                {{ $editingId ? __('associates.types.edit_heading') : __('associates.types.add_heading') }}
            </h3>

            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="type-name-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.name_en') }}</label>
                    <input id="type-name-en" type="text" maxlength="160" wire:model.defer="form.name_en"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('form.name_en') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="type-name-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.name_ne') }}</label>
                    <input id="type-name-ne" type="text" maxlength="160" wire:model.defer="form.name_ne"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                @if ($koActive)
                    <div>
                        <label for="type-name-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.name_ko') }}</label>
                        <input id="type-name-ko" type="text" maxlength="160" wire:model.defer="form.name_ko"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.name_ko') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="type-desc-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.description_en') }}</label>
                    <textarea id="type-desc-en" rows="3" maxlength="500" wire:model.defer="form.description_en"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('form.description_en') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="type-desc-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.description_ne') }}</label>
                    <textarea id="type-desc-ne" rows="3" maxlength="500" wire:model.defer="form.description_ne"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                </div>
                @if ($koActive)
                    <div>
                        <label for="type-desc-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.description_ko') }}</label>
                        <textarea id="type-desc-ko" rows="3" maxlength="500" wire:model.defer="form.description_ko"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('form.description_ko') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <div>
                    <label for="type-placement" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.placement') }}</label>
                    <x-admin.select id="type-placement" wire:model.defer="form.placement"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @foreach ($placements as $key => $label)
                            <option value="{{ $key }}">{{ __('associates.placements.'.$key) }}</option>
                        @endforeach
                    </x-admin.select>
                    @error('form.placement') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="type-order" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.order_index') }}</label>
                    <input id="type-order" type="number" min="0" max="65535" wire:model.defer="form.order_index"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div class="flex items-end">
                    <label class="flex items-center gap-2 text-sm font-semibold text-text" for="type-active">
                        <input id="type-active" type="checkbox" wire:model.defer="form.is_active"
                            class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                        {{ __('associates.fields.is_active') }}
                    </label>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2">
                <button type="button" wire:click="cancel"
                    class="inline-flex items-center px-3 py-1.5 text-sm font-semibold text-text-muted transition hover:text-text">
                    {{ __('associates.actions.cancel') }}
                </button>
                <button type="submit" wire:loading.attr="disabled"
                    class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    {{ __('associates.actions.save') }}
                </button>
            </div>
        </form>
    @endif

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        @if ($types->isEmpty())
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-stack text-3xl"></i>
                    <p class="text-sm">{{ __('associates.types.empty_title') }}</p>
                </div>
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                @foreach ($types as $type)
                    <x-admin.mobile.list-row
                        wire:key="m-type-{{ $type->id }}"
                        :title="$type->name_en"
                        :subtitle="trim(__('associates.placements.'.$type->placement).' · '.trans_choice(':count item|:count items', $type->associates_count, ['count' => $type->associates_count]), ' ·') ?: null"
                        :chevron="false">
                        <button type="button" wire:click="edit({{ $type->id }})" class="shrink-0 text-xs font-semibold text-brand-primary">
                            {{ __('associates.actions.edit') }}
                        </button>
                    </x-admin.mobile.list-row>
                @endforeach
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- List --}}
    @if ($types->isEmpty())
        <x-admin.empty-state class="hidden md:block" icon="ph-stack" :title="__('associates.types.empty_title')" :description="__('associates.types.empty_body')" />
    @else
        <div class="hidden md:block overflow-x-auto border border-border">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface/60 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-2.5">{{ __('associates.table.name') }}</th>
                        <th class="px-4 py-2.5">{{ __('associates.table.placement') }}</th>
                        <th class="px-4 py-2.5">{{ __('associates.table.count') }}</th>
                        <th class="px-4 py-2.5">{{ __('associates.table.status') }}</th>
                        <th class="px-4 py-2.5 text-right">{{ __('associates.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @foreach ($types as $type)
                        <tr wire:key="type-{{ $type->id }}" class="bg-white">
                            <td data-label="{{ __('associates.table.name') }}" class="px-4 py-3">
                                <p class="font-semibold text-text">{{ $type->name_en }}</p>
                                @if ($type->name_ne)
                                    <p class="text-xs text-text-muted">{{ $type->name_ne }}</p>
                                @endif
                            </td>
                            <td data-label="{{ __('associates.table.placement') }}" class="px-4 py-3 text-text-muted">{{ __('associates.placements.'.$type->placement) }}</td>
                            <td data-label="{{ __('associates.table.count') }}" class="px-4 py-3 text-text-muted">{{ $type->associates_count }}</td>
                            <td data-label="{{ __('associates.table.status') }}" class="px-4 py-3">
                                <x-admin.status-badge :status="$type->is_active ? 'active' : 'inactive'"
                                    :label="$type->is_active ? __('associates.status.active') : __('associates.status.inactive')" />
                            </td>
                            <td data-actions class="px-4 py-3">
                                <div class="flex items-center justify-end gap-3">
                                    <button type="button" wire:click="edit({{ $type->id }})"
                                        class="text-sm font-semibold text-brand-primary hover:underline">
                                        {{ __('associates.actions.edit') }}
                                    </button>
                                    <button type="button" wire:click="delete({{ $type->id }})"
                                        wire:confirm="{{ __('associates.actions.remove') }}?"
                                        class="text-sm font-semibold text-status-danger hover:underline">
                                        {{ __('associates.actions.remove') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
