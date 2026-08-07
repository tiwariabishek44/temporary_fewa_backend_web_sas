@php
    $inputClass = 'w-full border border-border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    $labelClass = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted';
    $errorClass = 'mt-1 text-xs text-status-danger';
@endphp

<div class="mx-auto md:max-w-2xl space-y-6 py-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header
        :title="$subOrgId ? __('suborgs.edit_title') : __('suborgs.create_title')"
        :eyebrow="__('suborgs.title')"
        :eyebrow-href="route('admin.sub-orgs.index')" />

    {{-- Page header --}}
    <div class="hidden md:flex items-center justify-between">
        <h1 class="text-xl font-semibold text-text">
            {{ $subOrgId ? __('suborgs.edit_title') : __('suborgs.create_title') }}
        </h1>
        <a href="{{ route('admin.sub-orgs.index') }}"
           class="border border-border px-4 py-1.5 text-sm text-text-muted hover:text-text">
            {{ __('suborgs.back_to_list') }}
        </a>
    </div>

    <div class="space-y-5 border border-border bg-surface p-6">
        {{-- Subdomain label --}}
        <div>
            <label class="{{ $labelClass }}" for="suborg-slug">
                {{ __('suborgs.slug') }} <span class="text-status-danger">*</span>
            </label>
            <input id="suborg-slug" type="text" class="{{ $inputClass }}" wire:model="slug" />
            <p class="mt-1 text-xs text-text-muted">{{ __('suborgs.slug_help') }}</p>
            @error('slug') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Name EN --}}
        <div>
            <label class="{{ $labelClass }}" for="suborg-name-en">
                {{ __('suborgs.name_en') }} <span class="text-status-danger">*</span>
            </label>
            <input id="suborg-name-en" type="text" class="{{ $inputClass }}" wire:model="name_en" />
            @error('name_en') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Name NE --}}
        <div>
            <label class="{{ $labelClass }}" for="suborg-name-ne">
                {{ __('suborgs.name_ne') }}
            </label>
            <input id="suborg-name-ne" type="text" class="{{ $inputClass }}" wire:model="name_ne" />
            @error('name_ne') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        @if ($koActive)
            {{-- Name KO (only when Korean is an active language) --}}
            <div>
                <label class="{{ $labelClass }}" for="suborg-name-ko">
                    {{ __('suborgs.name_ko') }}
                </label>
                <input id="suborg-name-ko" type="text" class="{{ $inputClass }}" wire:model="name_ko" />
                @error('name_ko') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
            </div>
        @endif

        {{-- Status --}}
        <div>
            <label class="{{ $labelClass }}" for="suborg-status">
                {{ __('suborgs.status') }}
            </label>
            <x-admin.select id="suborg-status" wire:model="status">
                <option value="active">{{ __('suborgs.active') }}</option>
                <option value="suspended">{{ __('suborgs.suspended') }}</option>
            </x-admin.select>
            @error('status') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Actions --}}
        <div class="flex items-center gap-3 border-t border-border pt-4">
            <button wire:click="save"
                    class="bg-brand-primary px-6 py-2 text-sm text-white hover:bg-brand-primary/90">
                {{ __('suborgs.save') }}
            </button>
            <a href="{{ route('admin.sub-orgs.index') }}"
               class="border border-border px-6 py-2 text-sm text-text hover:text-text-muted">
                {{ __('suborgs.cancel') }}
            </a>
        </div>
    </div>
</div>
