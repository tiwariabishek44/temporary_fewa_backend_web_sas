<form wire:submit.prevent="save" class="mx-auto md:max-w-3xl space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$heading" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />
    <div class="hidden md:flex items-center justify-between">
        <h1 class="text-2xl font-bold text-text">{{ $heading }}</h1>
        <a href="{{ route('admin.legal.index', ['tab' => 'categories']) }}" class="text-sm text-text-muted hover:text-text" wire:navigate>
            &larr; {{ __('legal.admin.actions.back') }}
        </a>
    </div>

    <section class="rounded-lg border border-border bg-white p-6 shadow-sm space-y-4">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="nameEn" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.name_en') }} <span class="text-status-danger">*</span></label>
                <input type="text" id="nameEn" wire:model.live="nameEn" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                @error('nameEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="nameNe" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.name_ne') }} <span class="text-status-danger">*</span></label>
                <input type="text" id="nameNe" wire:model.lazy="nameNe" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                @error('nameNe') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            @if ($koActive)
            <div>
                <label for="nameKo" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.name_ko') }}</label>
                <input type="text" id="nameKo" wire:model.lazy="nameKo" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                @error('nameKo') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            @endif
        </div>

        <div>
            <label for="slug" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.slug') }} <span class="text-status-danger">*</span></label>
            <input type="text" id="slug" wire:model.lazy="slug" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
            @error('slug') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="descriptionEn" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.description_en') }}</label>
                <textarea id="descriptionEn" wire:model.lazy="descriptionEn" rows="3" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary"></textarea>
                @error('descriptionEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="descriptionNe" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.description_ne') }}</label>
                <textarea id="descriptionNe" wire:model.lazy="descriptionNe" rows="3" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary"></textarea>
                @error('descriptionNe') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            @if ($koActive)
            <div>
                <label for="descriptionKo" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.description_ko') }}</label>
                <textarea id="descriptionKo" wire:model.lazy="descriptionKo" rows="3" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary"></textarea>
                @error('descriptionKo') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            @endif
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label for="sortOrder" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.sort_order') }}</label>
                <input type="number" id="sortOrder" wire:model.lazy="sortOrder" min="0" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                @error('sortOrder') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <label class="mt-7 flex items-center gap-2">
                <input type="checkbox" wire:model="isActive" class="h-4 w-4 rounded border border-border text-brand-primary focus:ring-brand-primary">
                <span class="text-sm font-medium text-text">{{ __('legal.admin.fields.is_active') }}</span>
            </label>
        </div>
    </section>

    <div class="flex items-center justify-end gap-3">
        <button type="submit"
            wire:loading.attr="disabled" wire:target="save"
            class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover disabled:cursor-wait disabled:opacity-75">
            <x-loading.button-spinner target="save" />
            {{ __('legal.admin.actions.save_category') }}
        </button>
    </div>
</form>
