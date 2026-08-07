{{--
    Shared registration-field editor form, used by BOTH the "create" and "edit"
    flows so the field-type-specific option UIs live in exactly one place.

    Required data:
      $prefix       string  Livewire property path root ('newRegistrationField' | 'editingField')
      $model        array   the working field array (read-only, for current values)
      $fieldTypes   array   RegistrationField::FIELD_TYPES
      $addOption    string  no-arg action name that appends a select/radio/checkbox option
      $removeOption string  action name(int $index) that removes one
      $submit       string  action name that persists the form
      $submitLabel  string  submit button caption
      $cancel       ?string optional action name that dismisses the form
--}}
@php($type = $model['field_type'] ?? 'text')

<div class="space-y-4">
    <div class="grid gap-4 md:grid-cols-2">
        <div class="space-y-1.5">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.fields.code') }}</label>
            <input type="text" wire:model="{{ $prefix }}.code" placeholder="e.g. business_type"
                class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            @error($prefix.'.code') <p class="text-xs text-danger">{{ $message }}</p> @enderror
        </div>
        <div class="space-y-1.5">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.fields.field_type') }}</label>
            <select wire:model.live="{{ $prefix }}.field_type"
                class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @foreach ($fieldTypes as $ft)
                    <option value="{{ $ft }}">{{ ucfirst($ft) }}</option>
                @endforeach
            </select>
            @error($prefix.'.field_type') <p class="text-xs text-danger">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <div class="space-y-1.5">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.fields.label_en') }}</label>
            <input type="text" wire:model="{{ $prefix }}.label_en"
                class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            @error($prefix.'.label_en') <p class="text-xs text-danger">{{ $message }}</p> @enderror
        </div>
        <div class="space-y-1.5">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.fields.label_ne') }}</label>
            <input type="text" wire:model="{{ $prefix }}.label_ne"
                class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            @error($prefix.'.label_ne') <p class="text-xs text-danger">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <div class="space-y-1.5">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.fields.placeholder_en') }}</label>
            <input type="text" wire:model="{{ $prefix }}.placeholder_en"
                class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        </div>
        <div class="space-y-1.5">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.fields.placeholder_ne') }}</label>
            <input type="text" wire:model="{{ $prefix }}.placeholder_ne"
                class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <div class="space-y-1.5">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.fields.help_text_en') }}</label>
            <textarea rows="2" wire:model="{{ $prefix }}.help_text_en"
                class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
        </div>
        <div class="space-y-1.5">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.fields.help_text_ne') }}</label>
            <textarea rows="2" wire:model="{{ $prefix }}.help_text_ne"
                class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
        </div>
    </div>

    {{-- Location depth --}}
    @if ($type === 'location')
        <div class="space-y-1.5 border-t border-border pt-4">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.location_level.label') }}</label>
            <select wire:model="{{ $prefix }}.options.level"
                class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="province">{{ __('settings.registration_fields.location_level.province') }}</option>
                <option value="district">{{ __('settings.registration_fields.location_level.district') }}</option>
                <option value="local_level">{{ __('settings.registration_fields.location_level.local_level') }}</option>
            </select>
        </div>
    @endif

    {{-- Allowed calendars (date fields) --}}
    @if ($type === 'date')
        <div class="space-y-2 border-t border-border pt-4">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.file.allowed_calendars') }}</label>
            <div class="flex flex-wrap items-center gap-5">
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" value="ad" wire:model="{{ $prefix }}.options.allowed_calendars"
                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('settings.registration_fields.file.calendar_ad') }}
                </label>
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" value="bs" wire:model="{{ $prefix }}.options.allowed_calendars"
                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('settings.registration_fields.file.calendar_bs') }}
                </label>
            </div>
            <p class="text-xs text-text-muted">{{ __('settings.registration_fields.file.calendars_hint') }}</p>
            @error($prefix.'.options.allowed_calendars') <p class="text-xs text-danger">{{ $message }}</p> @enderror
        </div>
    @endif

    {{-- File settings (file fields) --}}
    @if ($type === 'file')
        <div class="space-y-2 border-t border-border pt-4">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.file.accept') }}</label>
            <div class="flex flex-wrap items-center gap-5">
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" value="image/jpeg" wire:model="{{ $prefix }}.options.accept"
                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary"> JPEG
                </label>
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" value="image/png" wire:model="{{ $prefix }}.options.accept"
                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary"> PNG
                </label>
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" value="image/webp" wire:model="{{ $prefix }}.options.accept"
                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary"> WebP
                </label>
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" value="application/pdf" wire:model="{{ $prefix }}.options.accept"
                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary"> PDF
                </label>
            </div>
            @error($prefix.'.options.accept') <p class="text-xs text-danger">{{ $message }}</p> @enderror

            <div class="grid gap-3 pt-1 md:grid-cols-2">
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.file.max_kb') }}</label>
                    <input type="number" min="1" max="51200" wire:model="{{ $prefix }}.options.max_kb"
                        class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error($prefix.'.options.max_kb') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                </div>
                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center gap-2 text-sm text-text">
                        <input type="checkbox" wire:model="{{ $prefix }}.options.multiple"
                            class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                        {{ __('settings.registration_fields.file.multiple') }}
                    </label>
                </div>
            </div>
        </div>
    @endif

    {{-- Option repeater (select/radio/checkbox) --}}
    @if (in_array($type, ['select', 'radio', 'checkbox'], true))
        <div class="space-y-3 border-t border-border pt-4">
            <div class="flex items-center justify-between">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.registration_fields.fields.options') }}</label>
                <button type="button" wire:click="{{ $addOption }}" class="btn-ghost text-xs">
                    + {{ __('settings.registration_fields.actions.add_option') }}
                </button>
            </div>
            @error($prefix.'.options') <p class="text-xs text-danger">{{ $message }}</p> @enderror
            @php($opts = is_array($model['options'] ?? null) ? $model['options'] : [])
            @if (empty($opts))
                <p class="text-xs italic text-text-muted">{{ __('settings.registration_fields.labels.no_options') }}</p>
            @else
                @foreach ($opts as $optIdx => $option)
                    <div wire:key="{{ $prefix }}-opt-{{ $optIdx }}" class="flex items-start gap-3 border border-border bg-surface px-3 py-2">
                        <div class="grid flex-1 gap-3 md:grid-cols-3">
                            <div class="space-y-1">
                                <label class="text-xs text-text-muted">{{ __('settings.registration_fields.option.value') }}</label>
                                <input type="text" wire:model="{{ $prefix }}.options.{{ $optIdx }}.value"
                                    class="w-full border border-border bg-white px-2 py-1 text-xs text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @error($prefix.'.options.'.$optIdx.'.value') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs text-text-muted">{{ __('settings.registration_fields.option.label_en') }}</label>
                                <input type="text" wire:model="{{ $prefix }}.options.{{ $optIdx }}.label_en"
                                    class="w-full border border-border bg-white px-2 py-1 text-xs text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs text-text-muted">{{ __('settings.registration_fields.option.label_ne') }}</label>
                                <input type="text" wire:model="{{ $prefix }}.options.{{ $optIdx }}.label_ne"
                                    class="w-full border border-border bg-white px-2 py-1 text-xs text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                        </div>
                        <button type="button" wire:click="{{ $removeOption }}({{ $optIdx }})"
                            class="mt-5 text-danger hover:text-danger/80" title="{{ __('settings.registration_fields.actions.remove_option') }}">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                @endforeach
            @endif
        </div>
    @endif

    <div class="flex items-center justify-end gap-2 border-t border-border pt-4">
        @isset($cancel)
            <button type="button" wire:click="{{ $cancel }}" class="btn-ghost text-sm">
                {{ __('settings.registration_fields.actions.cancel') }}
            </button>
        @endisset
        <button type="button" wire:click="{{ $submit }}" class="btn-primary"
            wire:loading.attr="disabled" wire:target="{{ $submit }}" wire:loading.class="opacity-75 cursor-wait">
            {{ $submitLabel }}
        </button>
    </div>
</div>
