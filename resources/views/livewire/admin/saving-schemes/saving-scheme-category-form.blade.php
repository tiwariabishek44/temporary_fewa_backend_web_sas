<div>
    <form wire:submit="save" class="md:max-w-2xl space-y-4">
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.name_en') }}</label>
                <input type="text" wire:model="name_en" class="w-full border border-border px-3 py-2 text-sm">
                @error('name_en') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.name_ne') }}</label>
                <input type="text" wire:model="name_ne" class="w-full border border-border px-3 py-2 text-sm">
                @error('name_ne') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @if ($koActive)
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.name_ko') }}</label>
                <input type="text" wire:model="name_ko" class="w-full border border-border px-3 py-2 text-sm">
                @error('name_ko') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @endif
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.description_en') }}</label>
                <textarea wire:model="description_en" rows="3" class="w-full border border-border px-3 py-2 text-sm"></textarea>
                @error('description_en') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.description_ne') }}</label>
                <textarea wire:model="description_ne" rows="3" class="w-full border border-border px-3 py-2 text-sm"></textarea>
                @error('description_ne') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @if ($koActive)
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.description_ko') }}</label>
                <textarea wire:model="description_ko" rows="3" class="w-full border border-border px-3 py-2 text-sm"></textarea>
                @error('description_ko') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @endif
        </div>

        <div class="flex items-center gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.position') }}</label>
                <input type="number" min="0" wire:model="position" class="w-24 border border-border px-3 py-2 text-sm">
                @error('position') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <label class="mt-5 flex items-center gap-2 text-sm text-text">
                <input type="checkbox" wire:model="is_active"> {{ __('saving_schemes.fields.is_active') }}
            </label>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90">{{ __('Save') }}</button>
            <a href="{{ route('admin.saving-schemes.categories.index') }}" class="px-4 py-2 text-sm text-text-muted">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
