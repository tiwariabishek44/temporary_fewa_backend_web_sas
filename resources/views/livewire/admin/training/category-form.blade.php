<form wire:submit="save" class="md:max-w-2xl space-y-4 text-text">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$categoryId ? 'Edit Category' : 'New Category'" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <h1 class="hidden font-display text-2xl font-semibold text-text md:block">
        {{ $categoryId ? 'Edit Category' : 'New Category' }}
    </h1>

    <div>
        <x-forms.label required>Name (English)</x-forms.label>
        <input wire:model="name_en" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        @error('name_en') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="block text-text-muted text-xs uppercase mb-1">Name (Nepali)</label>
        <input wire:model="name_ne" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
    </div>

    @if ($koActive)
    <div>
        <label class="block text-text-muted text-xs uppercase mb-1">Name (Korean)</label>
        <input wire:model="name_ko" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        @error('name_ko') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
    </div>
    @endif

    <div>
        <label class="block text-text-muted text-xs uppercase mb-1">Description (English)</label>
        <textarea wire:model="description_en" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" rows="3"></textarea>
    </div>

    <div>
        <label class="block text-text-muted text-xs uppercase mb-1">Description (Nepali)</label>
        <textarea wire:model="description_ne" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" rows="3"></textarea>
    </div>

    @if ($koActive)
    <div>
        <label class="block text-text-muted text-xs uppercase mb-1">Description (Korean)</label>
        <textarea wire:model="description_ko" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" rows="3"></textarea>
        @error('description_ko') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
    </div>
    @endif

    <label class="inline-flex items-center text-sm text-text">
        <input type="checkbox" wire:model="is_active" class="mr-2"> Active
    </label>

    <div class="flex items-center gap-3 pt-2">
        <button type="submit" wire:loading.attr="disabled" wire:target="save" class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600 disabled:cursor-wait disabled:opacity-75"><x-loading.button-spinner target="save" />Save</button>
        <a href="{{ route('admin.training.categories') }}" class="text-sm text-text-muted hover:text-text">Cancel</a>
    </div>
</form>
