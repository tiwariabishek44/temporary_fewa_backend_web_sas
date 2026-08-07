@php
    $inputClass = 'w-full border border-border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    $labelClass = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted';
    $errorClass = 'mt-1 text-xs text-status-danger';
@endphp

<div class="mx-auto md:max-w-3xl space-y-6 py-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$networkId ? __('availability.edit_network_heading') : __('availability.add_network_heading')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    {{-- Page header --}}
    <div class="hidden items-center justify-between md:flex">
        <h1 class="text-xl font-semibold text-text">
            {{ $networkId ? __('availability.edit_network_heading') : __('availability.add_network_heading') }}
        </h1>
        <a href="{{ route('admin.availability.index') }}"
           class="border border-border px-4 py-1.5 text-sm text-text-muted hover:text-text">
            {{ __('availability.back_to_list') }}
        </a>
    </div>

    <div class="space-y-5 border border-border bg-surface p-6">

        {{-- Title EN --}}
        <div>
            <label class="{{ $labelClass }}" for="title-en">
                {{ __('availability.title_en') }} <span class="text-status-danger">*</span>
            </label>
            <input id="title-en" type="text" class="{{ $inputClass }}" wire:model="title_en" />
            @error('title_en') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Title NE --}}
        <div>
            <label class="{{ $labelClass }}" for="title-ne">
                {{ __('availability.title_ne') }}
            </label>
            <input id="title-ne" type="text" class="{{ $inputClass }}" wire:model="title_ne" />
            @error('title_ne') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Title KO — only when 'ko' is an active registry language --}}
        @if ($koActive)
            <div>
                <label class="{{ $labelClass }}" for="title-ko">
                    {{ __('availability.title_ko') }}
                </label>
                <input id="title-ko" type="text" class="{{ $inputClass }}" wire:model="title_ko" />
                @error('title_ko') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
            </div>
        @endif

        {{-- Description EN --}}
        <div>
            <label class="{{ $labelClass }}" for="description-en">
                {{ __('availability.description_en') }}
            </label>
            <textarea id="description-en" class="{{ $inputClass }} min-h-[100px]" wire:model="description_en"></textarea>
            @error('description_en') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Description NE --}}
        <div>
            <label class="{{ $labelClass }}" for="description-ne">
                {{ __('availability.description_ne') }}
            </label>
            <textarea id="description-ne" class="{{ $inputClass }} min-h-[100px]" wire:model="description_ne"></textarea>
            @error('description_ne') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Description KO — only when 'ko' is an active registry language --}}
        @if ($koActive)
            <div>
                <label class="{{ $labelClass }}" for="description-ko">
                    {{ __('availability.description_ko') }}
                </label>
                <textarea id="description-ko" class="{{ $inputClass }} min-h-[100px]" wire:model="description_ko"></textarea>
                @error('description_ko') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
            </div>
        @endif

        {{-- Status --}}
        <div>
            <label class="{{ $labelClass }}" for="status">
                {{ __('availability.col_status') }}
            </label>
            <x-admin.select id="status" class="{{ $inputClass }}" wire:model="status">
                <option value="draft">{{ __('availability.status_draft') }}</option>
                <option value="published">{{ __('availability.status_published') }}</option>
                <option value="closed">{{ __('availability.status_closed') }}</option>
            </x-admin.select>
            @error('status') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Cover banner (optional, 3:2). Mirrors the form-builder cropper flow:
             crop → Livewire temp upload → stored to the public disk on save. --}}
        <div class="space-y-3 border border-border bg-surface p-4">
            <div class="flex items-center justify-between">
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('availability.banner_label') }}</label>
                <span class="text-xs text-text-muted">{{ __('availability.banner_hint') }}</span>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="border border-border bg-white p-3 text-center">
                    @if ($bannerPreviewUrl)
                        <img src="{{ $bannerPreviewUrl }}" class="mx-auto w-full object-cover" style="aspect-ratio: 3 / 2;" alt="{{ __('availability.banner_preview_alt') }}">
                    @else
                        <div class="flex w-full items-center justify-center bg-surface text-xs text-text-muted" style="aspect-ratio: 3 / 2;">
                            {{ __('availability.banner_none') }}
                        </div>
                    @endif
                </div>
                <x-image-cropper
                    name="bannerUpload"
                    :aspect-ratio="3/2"
                    accept="image/jpeg,image/png,image/webp"
                    :remove-action="$bannerPreviewUrl ? 'removeBanner' : null"
                    help="{{ __('availability.banner_help') }}"
                    preview-class="h-20 w-32 object-cover"
                />
            </div>
            @error('bannerUpload') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Actions --}}
        <div class="flex items-center gap-3 border-t border-border pt-4">
            <button wire:click="save"
                    class="bg-brand-primary px-6 py-2 text-sm text-white hover:bg-brand-primary/90">
                {{ __('availability.save') }}
            </button>
            <button wire:click="saveAndNew"
                    class="border border-border px-6 py-2 text-sm text-text hover:text-text-muted">
                {{ __('availability.save_and_new') }}
            </button>
            <a href="{{ route('admin.availability.index') }}"
               class="border border-border px-6 py-2 text-sm text-text hover:text-text-muted">
                {{ __('availability.cancel') }}
            </a>

            @if ($networkId)
                <button wire:click="delete"
                        wire:confirm="{{ __('availability.confirm_delete') }}"
                        class="ml-auto text-sm text-status-danger hover:underline">
                    {{ __('availability.delete') }}
                </button>
            @endif
        </div>
    </div>
</div>
