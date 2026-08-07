@php
    $inputClass = 'w-full border border-border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    $labelClass = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted';
    $errorClass = 'mt-1 text-xs text-status-danger';
    $isNe = app()->getLocale() === 'ne';
@endphp

<div class="mx-auto md:max-w-3xl space-y-6 py-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="__('remittance.edit_page_content')" :eyebrow="__('remittance.hub_title')" :eyebrow-href="route('admin.remittance.index')" />

    {{-- Page header --}}
    <div class="hidden items-center justify-between md:flex">
        <h1 class="text-xl font-semibold text-text">{{ __('remittance.edit_page_content') }}</h1>
        <a href="{{ route('admin.remittance.index') }}"
           class="border border-border px-4 py-1.5 text-sm text-text-muted hover:text-text">
            {{ __('remittance.cancel') }}
        </a>
    </div>

    <div class="space-y-5 border border-border bg-surface p-6">
        @foreach ($definitions as $def)
            @php
                $fieldLabel = ($isNe && $def->label_ne) ? $def->label_ne : $def->label_en;
                $fieldId    = 'pf-' . $def->key;
            @endphp
            <div>
                <label class="{{ $labelClass }}" for="{{ $fieldId }}">
                    {{ $fieldLabel }}
                    @if ($def->required)
                        <span class="text-status-danger">*</span>
                    @endif
                </label>

                @switch($def->type)
                    @case('textarea')
                        <textarea id="{{ $fieldId }}"
                                  class="{{ $inputClass }} min-h-[88px]"
                                  wire:model="custom_fields.{{ $def->key }}"></textarea>
                        @break

                    @case('number')
                        <input id="{{ $fieldId }}" type="number"
                               class="{{ $inputClass }}"
                               wire:model="custom_fields.{{ $def->key }}" />
                        @break

                    @case('url')
                        <input id="{{ $fieldId }}" type="url"
                               placeholder="https://"
                               class="{{ $inputClass }}"
                               wire:model="custom_fields.{{ $def->key }}" />
                        @break

                    @case('color')
                        <div class="flex items-center gap-3">
                            <input id="{{ $fieldId }}" type="color"
                                   class="h-9 w-14 cursor-pointer border border-border bg-surface"
                                   wire:model="custom_fields.{{ $def->key }}" />
                            <input type="text" maxlength="7"
                                   class="{{ $inputClass }} max-w-[8rem] font-mono"
                                   placeholder="#RRGGBB"
                                   wire:model="custom_fields.{{ $def->key }}" />
                        </div>
                        @break

                    @case('date')
                        @php $allowed = \App\Support\Forms\CalendarSystem::normalize($def->allowed_calendars, $calendarConfig->defaultCalendar); @endphp
                        <x-forms.composite-date
                            :wire-model="'custom_fields.'.$def->key"
                            :allowed="$allowed"
                            :mode="$calendarConfig->bothRenderMode"
                            :default="$calendarConfig->defaultCalendar"
                            :required="$def->required"
                            :locale="app()->getLocale()" />
                        @break

                    @case('boolean')
                        <div class="flex items-center gap-2 pt-1">
                            <input id="{{ $fieldId }}" type="checkbox"
                                   class="border-border"
                                   wire:model="custom_fields.{{ $def->key }}" />
                            <label for="{{ $fieldId }}" class="text-sm text-text">{{ $fieldLabel }}</label>
                        </div>
                        @break

                    @case('select')
                        <x-admin.select id="{{ $fieldId }}" class="{{ $inputClass }}"
                                wire:model="custom_fields.{{ $def->key }}">
                            <option value="">—</option>
                            @foreach ((array) ($def->options ?? []) as $opt)
                                <option value="{{ $opt['value'] }}">
                                    {{ ($isNe && ($opt['label_ne'] ?? '')) ? $opt['label_ne'] : ($opt['label_en'] ?? $opt['value']) }}
                                </option>
                            @endforeach
                        </x-admin.select>
                        @break

                    @case('multiselect')
                        <div class="space-y-1 pt-1">
                            @foreach ((array) ($def->options ?? []) as $opt)
                                <label class="flex items-center gap-2 text-sm text-text">
                                    <input type="checkbox"
                                           class="border-border"
                                           wire:model="custom_fields.{{ $def->key }}"
                                           value="{{ $opt['value'] }}" />
                                    {{ ($isNe && ($opt['label_ne'] ?? '')) ? $opt['label_ne'] : ($opt['label_en'] ?? $opt['value']) }}
                                </label>
                            @endforeach
                        </div>
                        @break

                    @default
                        {{-- text --}}
                        <input id="{{ $fieldId }}" type="text"
                               class="{{ $inputClass }}"
                               wire:model="custom_fields.{{ $def->key }}" />
                @endswitch

                @error('custom_fields.' . $def->key)
                    <p class="{{ $errorClass }}">{{ $message }}</p>
                @enderror
            </div>
        @endforeach

        @if ($definitions->isEmpty())
            <p class="text-sm text-text-muted">{{ __('remittance.no_custom_fields') }}</p>
        @endif

        {{-- Actions --}}
        <div class="flex items-center gap-3 border-t border-border pt-4">
            <button wire:click="save"
                    class="bg-brand-primary px-6 py-2 text-sm text-white hover:bg-brand-primary/90">
                {{ __('remittance.save') }}
            </button>
            <a href="{{ route('admin.remittance.index') }}"
               class="border border-border px-6 py-2 text-sm text-text hover:text-text-muted">
                {{ __('remittance.cancel') }}
            </a>
        </div>
    </div>
</div>
