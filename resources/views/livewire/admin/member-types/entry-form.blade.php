@php
    $locale = app()->getLocale();
    $inputClass = 'w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
@endphp

<div class="mx-auto md:max-w-3xl space-y-6">
    <form wire:submit.prevent="save" class="border border-border bg-white p-6 shadow-sm space-y-6">
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($fields as $field)
                @php
                    $slug = $field['slug'];
                    $type = $field['type'] ?? 'text';
                    $label = $locale === 'ne' && filled($field['label_ne'] ?? null) ? $field['label_ne'] : $field['label_en'];
                    $required = (bool) ($field['required'] ?? false);
                    $model = 'values.'.$slug;
                    $errorKey = 'values.'.$slug;
                    $wide = in_array($type, ['textarea', 'richtext'], true);
                @endphp

                <div class="space-y-2 {{ $wide ? 'md:col-span-2' : '' }}">
                    <label class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ $label }}
                        @if ($required)
                            <span class="text-status-danger">*</span>
                        @endif
                    </label>

                    @switch($type)
                        @case('textarea')
                            <textarea rows="4" wire:model="{{ $model }}" class="{{ $inputClass }}"></textarea>
                            @break

                        @case('richtext')
                            <textarea rows="6" wire:model="{{ $model }}" class="{{ $inputClass }}"></textarea>
                            <p class="text-xs text-text-muted">{{ __('Basic HTML is allowed and will be sanitized on save.') }}</p>
                            @break

                        @case('number')
                            <input type="number" step="any" wire:model="{{ $model }}" class="{{ $inputClass }}">
                            @break

                        @case('date')
                            <input type="date" wire:model="{{ $model }}" class="{{ $inputClass }}">
                            @break

                        @case('url')
                            <input type="url" wire:model="{{ $model }}" placeholder="https://…" class="{{ $inputClass }}">
                            @break

                        @case('select')
                            <x-admin.select wire:model="{{ $model }}" class="{{ $inputClass }}">
                                <option value="">{{ __('Select…') }}</option>
                                @foreach (($field['options'] ?? []) as $option)
                                    @php
                                        $optLabel = $locale === 'ne' && filled($option['label_ne'] ?? null)
                                            ? $option['label_ne']
                                            : ($option['label_en'] ?? $option['value']);
                                    @endphp
                                    <option value="{{ $option['value'] }}">{{ $optLabel }}</option>
                                @endforeach
                            </x-admin.select>
                            @break

                        @case('image')
                            <x-image-cropper
                                :name="'values.'.$slug"
                                :preview="filled($values[$slug] ?? null) ? Storage::disk('public')->url($values[$slug]) : null"
                                :label="null"
                            />
                            @break

                        @default
                            <input type="text" wire:model="{{ $model }}" class="{{ $inputClass }}">
                    @endswitch

                    @error($errorKey)
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
        </div>

        {{-- Primary photo (separate from any schema image field) --}}
        <div class="border-t border-border pt-6">
            <x-image-cropper
                name="photo"
                :aspect-ratio="1"
                :preview="$entry?->photo_path ? Storage::disk('public')->url($entry->photo_path) : null"
                remove-action="removePhoto"
                :label="__('member-types.entries.photo_label')"
                :help="__('member-types.entries.photo_help')"
            />
        </div>

        <div class="grid gap-4 border-t border-border pt-6 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Publish status') }}</label>
                <x-admin.select wire:model="publishStatus" class="{{ $inputClass }}">
                    <option value="draft">{{ __('Draft') }}</option>
                    <option value="published">{{ __('Published') }}</option>
                    <option value="archived">{{ __('Archived') }}</option>
                </x-admin.select>
                @error('publishStatus')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-end">
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" wire:model="isActive" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('Active') }}
                </label>
            </div>
        </div>

        <div class="flex items-center justify-between border-t border-border pt-6">
            @if ($isEdit)
                <button type="button"
                    wire:click="delete"
                    onclick="if(!confirm('{{ __('member-types.entries.delete_confirm') }}')) { event.stopImmediatePropagation(); }"
                    class="inline-flex items-center gap-2 border border-status-danger/30 px-3 py-2 text-sm font-semibold text-status-danger transition hover:border-status-danger/60 focus:outline-none focus:ring-2 focus:ring-status-danger/40">
                    {{ __('member-types.entries.delete') }}
                </button>
            @else
                <span></span>
            @endif
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('Save') }}</button>
        </div>
    </form>
</div>
