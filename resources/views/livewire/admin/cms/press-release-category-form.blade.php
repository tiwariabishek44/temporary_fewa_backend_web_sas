<form wire:submit.prevent="save" class="md:max-w-3xl space-y-6">
    <header></header>

    <section class="space-y-5 border border-border bg-white p-6 shadow-sm">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('press_releases.admin.categories.fields.name_en') }} <span class="text-status-danger">*</span>
                </label>
                <input
                    type="text"
                    wire:model.defer="form.name_en"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
                @error('form.name_en') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('press_releases.admin.categories.fields.name_ne') }}
                </label>
                <input
                    type="text"
                    wire:model.defer="form.name_ne"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
                @error('form.name_ne') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            @if ($koActive)
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('press_releases.admin.categories.fields.name_ko') }}
                    </label>
                    <input
                        type="text"
                        wire:model.defer="name_ko"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    >
                    @error('name_ko') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>

        <div class="flex items-center gap-3">
            <input
                type="checkbox"
                wire:model="isActive"
                id="pressReleaseCategoryActive"
                class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40"
            >
            <label for="pressReleaseCategoryActive" class="text-sm text-text">
                {{ __('press_releases.admin.categories.fields.is_active') }}
            </label>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <a href="{{ route('admin.press-releases.index', ['tab' => 'categories']) }}" class="btn-ghost text-sm">
            {{ __('common.cancel') }}
        </a>
        <button type="submit" class="btn-primary text-sm" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
            {{ __('common.save') }}
        </button>
    </div>
</form>
