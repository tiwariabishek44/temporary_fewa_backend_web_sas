<form wire:submit="save" class="space-y-4 text-text">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$systemicId ? 'Edit Systemic' : 'New Systemic'" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <div class="grid grid-cols-1 lg:grid-cols-[1fr_320px] gap-6">

        <div class="space-y-3">
            <h1 class="hidden md:block font-display text-2xl font-semibold text-text">
                {{ $systemicId ? 'Edit Systemic' : 'New Systemic' }}
            </h1>

            <div>
                <x-forms.label required>Name</x-forms.label>
                <input wire:model="name"
                       class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('name') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">Parent Systemic</label>
                <x-admin.select wire:model="parent_id"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">— None —</option>
                    @foreach($candidates as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </x-admin.select>
                @error('parent_id') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">Sort Order</label>
                <input type="number" wire:model="sort_order" min="0"
                       class="w-full max-w-xs border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('sort_order') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="space-y-3">
            <label class="inline-flex items-center text-sm text-text">
                <input type="checkbox" wire:model="is_active" class="mr-2"> Active
            </label>

            <button type="submit"
                    wire:loading.attr="disabled" wire:target="save"
                    class="mt-4 inline-flex w-full items-center justify-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600 disabled:cursor-wait disabled:opacity-75">
                <x-loading.button-spinner target="save" />
                Save
            </button>

            <a href="{{ route('admin.medicines.systemics.index') }}"
               class="mt-2 inline-flex w-full items-center justify-center gap-2 border border-border bg-white px-4 py-2 text-sm text-text hover:bg-surface-alt">
                Back to list
            </a>
        </div>
    </div>
</form>
