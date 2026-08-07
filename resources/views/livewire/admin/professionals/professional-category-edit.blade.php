<div class="space-y-6 max-w-3xl">
    <h1 class="text-xl font-semibold text-text">{{ __('professionals.category_form_edit_heading') }}: {{ $category->name_en }}</h1>

    <form wire:submit.prevent="save" class="space-y-3 border border-border p-6 bg-white">
        <label class="block">
            <span class="text-sm text-text-muted">{{ __('professionals.field_key') }} <span class="text-status-danger">*</span></span>
            <input wire:model="key" class="block w-full mt-1 border border-border p-2">
            @error('key') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
        </label>
        <label class="block">
            <span class="text-sm text-text-muted">{{ __('professionals.field_name_en') }} <span class="text-status-danger">*</span></span>
            <input wire:model="name_en" class="block w-full mt-1 border border-border p-2">
            @error('name_en') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
        </label>
        <label class="block">
            <span class="text-sm text-text-muted">{{ __('professionals.field_name_ne') }}</span>
            <input wire:model="name_ne" class="block w-full mt-1 border border-border p-2">
            @error('name_ne') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
        </label>
        @if ($koActive)
            <label class="block">
                <span class="text-sm text-text-muted">{{ __('professionals.field_name_ko') }}</span>
                <input wire:model="name_ko" class="block w-full mt-1 border border-border p-2">
                @error('name_ko') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </label>
        @endif
        <label class="block">
            <span class="text-sm text-text-muted">{{ __('professionals.field_description_en') }}</span>
            <textarea wire:model="description_en" class="block w-full mt-1 border border-border p-2" rows="3"></textarea>
            @error('description_en') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
        </label>
        <label class="block">
            <span class="text-sm text-text-muted">{{ __('professionals.field_description_ne') }}</span>
            <textarea wire:model="description_ne" class="block w-full mt-1 border border-border p-2" rows="3"></textarea>
            @error('description_ne') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
        </label>
        @if ($koActive)
            <label class="block">
                <span class="text-sm text-text-muted">{{ __('professionals.field_description_ko') }}</span>
                <textarea wire:model="description_ko" class="block w-full mt-1 border border-border p-2" rows="3"></textarea>
                @error('description_ko') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </label>
        @endif
        <label class="block">
            <span class="text-sm text-text-muted">{{ __('professionals.field_position') }}</span>
            <input type="number" wire:model="position" class="block w-32 mt-1 border border-border p-2">
            @error('position') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
        </label>
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" wire:model="is_active"> <span class="text-sm text-text">{{ __('professionals.field_active') }}</span>
        </label>
        <div><button type="submit" class="bg-brand-primary text-white px-5 py-2">{{ __('professionals.save') }}</button></div>
    </form>

    <livewire:admin.professionals.professional-field-definition-manager :categoryId="$category->id" />
</div>
