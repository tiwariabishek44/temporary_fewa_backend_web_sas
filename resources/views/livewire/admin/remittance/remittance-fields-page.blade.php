<div class="space-y-6">
    {{-- Back to hub --}}
    <a href="{{ route('admin.remittance.index') }}"
       class="inline-flex items-center gap-1 text-sm text-text-muted hover:text-brand-primary">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M11 17l-5-5m0 0l5-5m-5 5h12"/>
        </svg>
        {{ __('remittance.back_to_remittance') }}
    </a>

    {{-- Field list --}}
    <div class="border border-border bg-surface">
        <div class="flex items-center justify-between border-b border-border px-6 py-4">
            <h2 class="text-base font-medium text-text">{{ __('remittance.custom_fields') }}</h2>
            @if (! $showForm)
                <button wire:click="startNew" class="bg-brand-primary px-4 py-1.5 text-sm text-white">
                    + {{ __('remittance.add_field') }}
                </button>
            @endif
        </div>

        <table class="w-full text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-6 py-2">{{ __('remittance.col_key') }}</th>
                    <th class="px-3 py-2">{{ __('remittance.col_scope') }}</th>
                    <th class="px-3 py-2">{{ __('remittance.col_label') }}</th>
                    <th class="px-3 py-2">{{ __('remittance.col_type') }}</th>
                    <th class="px-3 py-2">{{ __('remittance.col_required') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($fields as $f)
                    <tr class="border-b border-border">
                        <td class="px-6 py-2 font-mono text-xs text-text-muted">{{ $f->key }}</td>
                        <td class="px-3 py-2">
                            <span class="inline-flex items-center rounded-full border border-border px-2 py-0.5 text-xs text-text-muted">
                                {{ $f->scope === 'page' ? __('remittance.scope_page') : __('remittance.scope_entry') }}
                            </span>
                        </td>
                        <td class="px-3 py-2">{{ $f->label_en }}</td>
                        <td class="px-3 py-2">{{ $f->type }}</td>
                        <td class="px-3 py-2">{{ $f->required ? __('remittance.yes') : __('remittance.no') }}</td>
                        <td class="px-3 py-2">
                            <div class="flex items-center gap-3">
                                <button wire:click="moveUp({{ $f->id }})" class="text-text-muted hover:text-text" title="{{ __('remittance.move_up') }}">&#8593;</button>
                                <button wire:click="moveDown({{ $f->id }})" class="text-text-muted hover:text-text" title="{{ __('remittance.move_down') }}">&#8595;</button>
                                <button wire:click="edit({{ $f->id }})" class="text-xs text-text-muted hover:text-text">{{ __('remittance.edit') }}</button>
                                <button wire:click="delete({{ $f->id }})"
                                        wire:confirm="{{ __('remittance.delete_confirm') }}"
                                        class="text-xs text-status-danger">{{ __('remittance.delete') }}</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-4 text-center text-text-muted">{{ __('remittance.no_custom_fields') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Create / Edit form --}}
    @if ($showForm)
        <div class="border border-border bg-surface p-6 space-y-4">
            <h3 class="text-sm font-medium text-text">
                {{ $editingId ? __('remittance.edit_field') : __('remittance.add_field') }}
            </h3>

            @if ($editingId)
                <p class="text-xs text-text-muted">{{ __('remittance.key_immutable_note') }} {{ __('remittance.scope_immutable_note') }}</p>
            @endif

            {{-- Scope (immutable after create) --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('remittance.scope') }} <span class="text-status-danger">*</span></label>
                    @if ($editingId)
                        <p class="border border-border bg-surface p-2 text-sm text-text-muted">
                            {{ $form['scope'] === 'page' ? __('remittance.scope_page') : __('remittance.scope_entry') }}
                        </p>
                    @else
                        <x-admin.select wire:model="form.scope" class="w-full border border-border bg-surface p-2 text-sm text-text">
                            @foreach ($availableScopes as $scope)
                                <option value="{{ $scope }}">{{ $scope === 'page' ? __('remittance.scope_page') : __('remittance.scope_entry') }}</option>
                            @endforeach
                        </x-admin.select>
                    @endif
                    @error('form.scope') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('remittance.label_en') }} <span class="text-status-danger">*</span></label>
                    <input wire:model="form.label_en" type="text" class="w-full border border-border bg-surface p-2 text-sm text-text">
                    @error('form.label_en') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('remittance.label_ne') }}</label>
                    <input wire:model="form.label_ne" type="text" class="w-full border border-border bg-surface p-2 text-sm text-text">
                    @error('form.label_ne') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @if ($koActive)
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('remittance.label_ko') }}</label>
                    <input wire:model="form.label_ko" type="text" class="w-full border border-border bg-surface p-2 text-sm text-text">
                    @error('form.label_ko') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @endif
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs text-text-muted">{{ __('remittance.type') }} <span class="text-status-danger">*</span></label>
                    <x-admin.select wire:model.live="form.type" class="w-full border border-border bg-surface p-2 text-sm text-text">
                        @foreach ($availableTypes as $type)
                            <option value="{{ $type }}">{{ ucfirst($type) }}</option>
                        @endforeach
                    </x-admin.select>
                    @error('form.type') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="flex items-center gap-2 pt-5">
                    <input type="checkbox" wire:model="form.required" id="field-required" class="border-border">
                    <label for="field-required" class="text-sm text-text">{{ __('remittance.required') }}</label>
                </div>
            </div>

            {{-- Allowed calendars (date fields only) --}}
            @if ($form['type'] === 'date')
                <div>
                    <label class="mb-1 block text-xs font-medium text-text-muted">{{ __('remittance.allowed_calendars') }}</label>
                    <div class="flex items-center gap-4">
                        <label class="flex items-center gap-1.5 text-sm text-text">
                            <input type="checkbox" wire:model="form.allowed_calendars" value="ad" class="border-border">
                            {{ __('remittance.calendar_ad') }}
                        </label>
                        <label class="flex items-center gap-1.5 text-sm text-text">
                            <input type="checkbox" wire:model="form.allowed_calendars" value="bs" class="border-border">
                            {{ __('remittance.calendar_bs') }}
                        </label>
                    </div>
                    @error('form.allowed_calendars') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            @endif

            {{-- Options editor for select / multiselect --}}
            @if (in_array($form['type'], ['select', 'multiselect']))
                <div class="space-y-2">
                    <label class="block text-xs font-medium text-text-muted">{{ __('remittance.options') }}</label>
                    @foreach ($form['options'] as $idx => $opt)
                        <div class="grid grid-cols-3 gap-2">
                            <input wire:model="form.options.{{ $idx }}.value"
                                   placeholder="{{ __('remittance.option_value') }}"
                                   class="border border-border bg-surface p-2 text-sm text-text">
                            <input wire:model="form.options.{{ $idx }}.label_en"
                                   placeholder="{{ __('remittance.option_label_en') }}"
                                   class="border border-border bg-surface p-2 text-sm text-text">
                            <div class="flex gap-2">
                                <input wire:model="form.options.{{ $idx }}.label_ne"
                                       placeholder="{{ __('remittance.option_label_ne') }}"
                                       class="flex-1 border border-border bg-surface p-2 text-sm text-text">
                                <button wire:click="removeOption({{ $idx }})" class="px-2 text-status-danger">&times;</button>
                            </div>
                        </div>
                    @endforeach
                    <button wire:click="addOption" class="border border-border px-3 py-1 text-xs text-text-muted hover:text-text">
                        + {{ __('remittance.add_option') }}
                    </button>
                    @error('form.options') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="flex gap-3 pt-2">
                <button wire:click="save" class="bg-brand-primary px-5 py-2 text-sm text-white">{{ __('remittance.save') }}</button>
                <button wire:click="cancel" class="border border-border px-5 py-2 text-sm text-text">{{ __('remittance.cancel') }}</button>
            </div>
        </div>
    @endif
</div>
