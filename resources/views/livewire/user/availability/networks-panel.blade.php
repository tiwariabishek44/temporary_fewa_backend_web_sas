@php
    $isNe = app()->getLocale() === 'ne';
    $inputClass = 'w-full border border-border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    $labelClass = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted';
    $errorClass = 'mt-1 text-xs text-status-danger';
@endphp

<section class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold text-text">{{ __('availability.owner_title') }}</h1>
    </div>

    @if ($items->isEmpty())
        <div class="border border-dashed border-border bg-surface px-4 py-12 text-center text-sm text-text-muted">
            {{ __('availability.owner_empty') }}
        </div>
    @else
        <div class="space-y-4">
            @foreach ($items as $item)
                @php
                    $network = $item['network'];
                    $status = $item['status'];
                    $badgeClass = match ($status) {
                        'approved' => 'bg-status-success/10 text-status-success',
                        'pending' => 'bg-status-warning/10 text-status-warning',
                        'rejected' => 'bg-status-danger/10 text-status-danger',
                        default => 'bg-surface-2 text-text-muted',
                    };
                    $statusLabel = match ($status) {
                        'approved' => __('availability.owner_status_approved'),
                        'pending' => __('availability.owner_status_pending'),
                        'rejected' => __('availability.owner_status_rejected'),
                        default => __('availability.owner_status_none'),
                    };
                @endphp
                <div class="border border-border bg-surface p-5 space-y-3" wire:key="network-{{ $network->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-base font-semibold text-text">{{ $network->title(app()->getLocale()) }}</h2>
                            @php $description = $isNe ? ($network->description_ne ?: $network->description_en) : $network->description_en; @endphp
                            @if ($description)
                                <p class="mt-1 text-sm text-text-muted">{{ $description }}</p>
                            @endif
                        </div>
                        <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $badgeClass }}">
                            {{ $statusLabel }}
                        </span>
                    </div>

                    @if ($status === 'rejected' && $item['reject_reason'])
                        <p class="text-xs text-status-danger">
                            {{ __('availability.owner_reject_reason') }}: {{ $item['reject_reason'] }}
                        </p>
                    @endif

                    <button wire:click="openForm({{ $network->id }})"
                            class="bg-brand-primary px-4 py-1.5 text-sm text-white hover:bg-brand-primary/90">
                        {{ $status === 'none' ? __('availability.owner_submit') : __('availability.owner_update') }}
                    </button>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Submit / update modal --}}
    @if ($showForm && $activeNetwork)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-lg max-h-[90vh] overflow-y-auto border border-border bg-surface p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-border pb-3">
                    <h2 class="text-base font-semibold text-text">{{ $activeNetwork->title(app()->getLocale()) }}</h2>
                    <button wire:click="closeForm" class="text-text-muted hover:text-text" aria-label="{{ __('availability.cancel') }}">&times;</button>
                </div>

                <p class="text-sm text-text-muted">
                    <span class="font-semibold text-text">{{ __('availability.owner_business') }}:</span>
                    {{ $activeBusinessName }}
                </p>

                {{-- Available? (required) --}}
                <div>
                    <label class="{{ $labelClass }}">
                        {{ __('availability.owner_available_label') }} <span class="text-status-danger">*</span>
                    </label>
                    <div class="flex gap-4">
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="radio" class="border-border" wire:model="available" value="1" />
                            {{ __('availability.owner_yes') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="radio" class="border-border" wire:model="available" value="0" />
                            {{ __('availability.owner_no') }}
                        </label>
                    </div>
                    @error('available')
                        <p class="{{ $errorClass }}">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Network-defined custom fields --}}
                @foreach ($activeFields as $field)
                    @php
                        $fieldLabel = ($isNe && $field->label_ne) ? $field->label_ne : $field->label_en;
                        $fieldId = 'avail-field-'.$field->key;
                        $options = (array) ($field->options_json ?? []);
                    @endphp
                    <div>
                        <label class="{{ $labelClass }}" for="{{ $fieldId }}">
                            {{ $fieldLabel }}
                            @if ($field->is_required)
                                <span class="text-status-danger">*</span>
                            @endif
                        </label>

                        @switch($field->type)
                            @case('textarea')
                                <textarea id="{{ $fieldId }}"
                                          class="{{ $inputClass }} min-h-[88px]"
                                          wire:model="custom_fields.{{ $field->key }}"></textarea>
                                @break

                            @case('number')
                                <input id="{{ $fieldId }}" type="number"
                                       class="{{ $inputClass }}"
                                       wire:model="custom_fields.{{ $field->key }}" />
                                @break

                            @case('url')
                                <input id="{{ $fieldId }}" type="url" placeholder="https://"
                                       class="{{ $inputClass }}"
                                       wire:model="custom_fields.{{ $field->key }}" />
                                @break

                            @case('phone')
                                <input id="{{ $fieldId }}" type="tel"
                                       class="{{ $inputClass }}"
                                       wire:model="custom_fields.{{ $field->key }}" />
                                @break

                            @case('date')
                                <input id="{{ $fieldId }}" type="date"
                                       class="{{ $inputClass }}"
                                       wire:model="custom_fields.{{ $field->key }}" />
                                @break

                            @case('select')
                                <select id="{{ $fieldId }}" class="{{ $inputClass }}"
                                        wire:model="custom_fields.{{ $field->key }}">
                                    <option value="">—</option>
                                    @foreach ($options as $opt)
                                        <option value="{{ $opt['value'] }}">
                                            {{ ($isNe && ($opt['label_ne'] ?? '')) ? $opt['label_ne'] : ($opt['label_en'] ?? $opt['value']) }}
                                        </option>
                                    @endforeach
                                </select>
                                @break

                            @case('radio')
                                <div class="space-y-1 pt-1">
                                    @foreach ($options as $opt)
                                        <label class="flex items-center gap-2 text-sm text-text">
                                            <input type="radio" class="border-border"
                                                   wire:model="custom_fields.{{ $field->key }}"
                                                   value="{{ $opt['value'] }}" />
                                            {{ ($isNe && ($opt['label_ne'] ?? '')) ? $opt['label_ne'] : ($opt['label_en'] ?? $opt['value']) }}
                                        </label>
                                    @endforeach
                                </div>
                                @break

                            @case('checkbox')
                                <div class="space-y-1 pt-1">
                                    @foreach ($options as $opt)
                                        <label class="flex items-center gap-2 text-sm text-text">
                                            <input type="checkbox" class="border-border"
                                                   wire:model="custom_fields.{{ $field->key }}"
                                                   value="{{ $opt['value'] }}" />
                                            {{ ($isNe && ($opt['label_ne'] ?? '')) ? $opt['label_ne'] : ($opt['label_en'] ?? $opt['value']) }}
                                        </label>
                                    @endforeach
                                </div>
                                @break

                            @default
                                <input id="{{ $fieldId }}" type="text"
                                       class="{{ $inputClass }}"
                                       wire:model="custom_fields.{{ $field->key }}" />
                        @endswitch

                        @error('custom_fields.'.$field->key)
                            <p class="{{ $errorClass }}">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <div class="flex items-center gap-3 border-t border-border pt-4">
                    <button wire:click="submit"
                            class="bg-brand-primary px-6 py-2 text-sm text-white hover:bg-brand-primary/90">
                        {{ __('availability.save') }}
                    </button>
                    <button wire:click="closeForm"
                            class="border border-border px-6 py-2 text-sm text-text hover:text-text-muted">
                        {{ __('availability.cancel') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</section>
