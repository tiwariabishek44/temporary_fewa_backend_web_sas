@php
    $inputClass = 'w-full border border-border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    $labelClass = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted';
    $errorClass = 'mt-1 text-xs text-status-danger';
@endphp

<div class="mx-auto md:max-w-3xl space-y-6 py-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$network->title_en" :eyebrow="__('availability.fields')" :eyebrow-href="route('admin.availability.index')" />

    {{-- Page header --}}
    <div class="hidden items-center justify-between md:flex">
        <h1 class="text-xl font-semibold text-text">
            {{ $network->title_en }} — {{ __('availability.fields') }}
        </h1>
        <a href="{{ route('admin.availability.index') }}"
           class="border border-border px-4 py-1.5 text-sm text-text-muted hover:text-text">
            {{ __('availability.back_to_list') }}
        </a>
    </div>

    {{-- Add / edit form --}}
    <form wire:submit="save" class="space-y-5 border border-border bg-surface p-6">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="{{ $labelClass }}" for="label-en">
                    {{ __('availability.col_title') }} (EN) <span class="text-status-danger">*</span>
                </label>
                <input id="label-en" type="text" class="{{ $inputClass }}" wire:model="form.label_en" />
                @error('form.label_en') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="{{ $labelClass }}" for="label-ne">
                    {{ __('availability.col_title') }} (NE)
                </label>
                <input id="label-ne" type="text" class="{{ $inputClass }}" wire:model="form.label_ne" />
                @error('form.label_ne') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
            </div>
            @if ($koActive)
                <div>
                    <label class="{{ $labelClass }}" for="label-ko">
                        {{ __('availability.col_title') }} (KO)
                    </label>
                    <input id="label-ko" type="text" class="{{ $inputClass }}" wire:model="form.label_ko" />
                    @error('form.label_ko') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="{{ $labelClass }}" for="field-type">Type</label>
                {{-- Type stays editable on both create and edit. Locking it once a
                     network has approved submissions is a Phase-2 concern — not
                     needed yet since no submission pipeline reads these fields. --}}
                <x-admin.select id="field-type" class="{{ $inputClass }}" wire:model="form.type">
                    @foreach ($types as $t)
                        <option value="{{ $t }}">{{ ucfirst($t) }}</option>
                    @endforeach
                </x-admin.select>
                @error('form.type') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-center gap-2 pt-5">
                <input type="checkbox" id="field-required" wire:model="form.is_required" class="border-border" />
                <label for="field-required" class="text-sm text-text">{{ __('availability.required') }}</label>
            </div>
        </div>

        <div class="flex items-center gap-3 border-t border-border pt-4">
            <button type="submit" class="bg-brand-primary px-6 py-2 text-sm text-white hover:bg-brand-primary/90">
                {{ __('availability.save') }}
            </button>
            @if ($form['id'])
                <button type="button" wire:click="cancel" class="border border-border px-6 py-2 text-sm text-text hover:text-text-muted">
                    {{ __('availability.cancel') }}
                </button>
            @endif
        </div>
    </form>

    {{-- Field list --}}
    <div class="border border-border bg-surface">
        <div class="border-b border-border px-6 py-4">
            <h2 class="text-base font-medium text-text">{{ __('availability.fields') }}</h2>
        </div>
        <ul class="divide-y divide-border">
            @forelse ($fields as $field)
                <li class="flex items-center justify-between px-6 py-3 text-sm text-text">
                    <span>
                        {{ $field->label_en }}
                        <span class="text-text-muted">({{ $field->type }} · {{ $field->key }}{{ $field->is_required ? ' · '.__('availability.required') : '' }})</span>
                    </span>
                    <span class="flex items-center gap-3">
                        <button type="button" wire:click="edit({{ $field->id }})" class="text-xs text-text-muted hover:text-text">{{ __('availability.edit') }}</button>
                        <button type="button" wire:click="delete({{ $field->id }})" wire:confirm="{{ __('availability.confirm_delete_field') }}" class="text-xs text-status-danger">{{ __('availability.delete') }}</button>
                    </span>
                </li>
            @empty
                <li class="px-6 py-8 text-center text-text-muted">{{ __('availability.no_fields') }}</li>
            @endforelse
        </ul>
    </div>
</div>
